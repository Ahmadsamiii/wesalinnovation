#!/usr/bin/env bash
#
# نشر بوابة وصال (تطبيق Laravel في portal/) على الخادم.
#
#     bash portal/deploy.sh           نشر
#     bash portal/deploy.sh --check   فحص الخادم فقط، بلا نشر
#
# لا يستدعيه deploy.sh الجذري: نشر البوابة خطوة تُشغَّل بقصد. التجهيز أول مرة
# في portal/DEPLOY.md.
#
# كل نشر إصدار كامل في releases/، و current رابط رمزي لا يُبدَّل إلا بعد نجاح
# البناء والنسخ الاحتياطي والترحيل. ‎.env والتخزين (قوالب العروض وملفات المشاريع
# والسجلات) في shared/ مشتركة بين الإصدارات.

set -euo pipefail

CHECK_ONLY=0
[ "${1:-}" = "--check" ] && CHECK_ONLY=1

REPO_DIR="${WESAL_REPO:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
SRC="$REPO_DIR/portal"
BASE="${PORTAL_BASE:-$HOME/wesal-portal}"
SHARED="$BASE/shared"
RELEASES="$BASE/releases"
CURRENT="$BASE/current"
BACKUPS="${PORTAL_BACKUPS:-$HOME/wesal-backups/portal}"
KEEP_RELEASES=5
KEEP_BACKUPS=10
MIN_PHP=8.4.1
EXTENSIONS=(ctype dom fileinfo filter hash iconv intl json libxml mbstring openssl pcre session tokenizer zlib pdo_mysql)

PHP=""
COMPOSER=""
PHP_HANDLER=""
PROBLEMS=0
DOCROOT_LINKED=0
IN_MAINTENANCE=0
SWITCHED=0
release=""
previous=""
probe_dir=""
db_conf=""

say() { printf '\n\033[1m%s\033[0m\n' "$*"; }
ok()  { printf '  \033[32m✓\033[0m %s\n' "$*"; }
die() {
    printf '\n\033[31m✗ %s\033[0m\n' "$*" >&2
    exit 1
}
# عائق يمنع النشر: يوقفه فورًا، ويُعَدّ في وضع الفحص ليكتمل التقرير.
problem() {
    [ "$CHECK_ONLY" -eq 1 ] || die "$*"
    printf '  \033[31m✗\033[0m %s\n' "$*"
    PROBLEMS=$((PROBLEMS + 1))
}

remove_probe() {
    [ -z "$probe_dir" ] || rm -rf "$probe_dir"
    probe_dir=""
}

# عند أي خروج: لا يبقى ملف فحص ولا إصدار لم يكتمل، ولا صيانة بلا تنبيه.
on_exit() {
    [ -z "$db_conf" ] || rm -f "$db_conf"
    remove_probe
    [ "$SWITCHED" -eq 1 ] || [ -z "$release" ] || rm -rf "$release"
    [ "$IN_MAINTENANCE" -eq 0 ] || printf '  البوابة في وضع الصيانة. بعد الإصلاح: %s %s/artisan up\n' "$PHP" "$CURRENT" >&2
}
trap on_exit EXIT
trap 'exit 130' HUP INT TERM

# قيمة من shared/.env كما يقرؤها التطبيق: تنصيص محيط، أو قيمة تنتهي عند #.
env_value() {
    [ -f "$SHARED/.env" ] || return 0
    local raw
    raw="$({ grep -E "^$1[[:space:]]*=" "$SHARED/.env" || true; } | tail -1 | cut -d= -f2- | tr -d '\r' \
        | sed -e 's/^[[:space:]]*//' -e 's/[[:space:]]*$//')"
    case "$raw" in
      \"*) raw="${raw#\"}"; printf '%s' "${raw%%\"*}" ;;
      \'*) raw="${raw#\'}"; printf '%s' "${raw%%\'*}" ;;
      *) printf '%s' "${raw%%#*}" | sed 's/[[:space:]]*$//' ;;
    esac
}

# قيمة فيها مسافة أو # بلا تنصيص تُقطع أو تُفسد الملف. تُطبع الأسماء لا القيم.
unquoted_keys() {
    sed -e 's/\r$//' -e 's/[[:space:]]*$//' "$SHARED/.env" \
        | awk -F= '/^[A-Za-z_][A-Za-z0-9_]*=/ { v = substr($0, index($0, "=") + 1)
              if (v !~ /^["\047]/ && v ~ /[#[:space:]]/) printf "%s ", $1 }'
}

# إعداد نشر: متغير البيئة أولًا، ثم shared/.env، ثم القيمة الافتراضية.
setting() {
    local value="${!1:-}"
    [ -n "$value" ] || value="$(env_value "$1")"
    printf '%s' "${value:-${2:-}}"
}

expect() {
    [ "$(env_value "$1")" = "$2" ] || problem "$1 في .env يجب أن تكون $2."
}

check_env() {
    [ -f "$SHARED/.env" ] || { problem "لا يوجد $SHARED/.env (DEPLOY.md، الخطوة ٢)."; return 0; }
    [ -n "$(env_value APP_KEY)" ] || problem "APP_KEY فارغ في .env."
    local keys
    keys="$(unquoted_keys)"
    [ -z "$keys" ] || problem "ضع قيمة هذه المتغيرات بين علامتي تنصيص: $keys"
    expect APP_ENV production
    expect APP_DEBUG false
    expect MAIL_MAILER smtp
    [ -n "$(env_value MAIL_HOST)" ] || problem "MAIL_HOST فارغ، فلا تصل رموز الدخول ولا الدعوات."
    case "$(env_value DB_CONNECTION)" in
      mariadb|mysql) ;;
      *) problem "DB_CONNECTION في .env يجب أن تكون mariadb أو mysql." ;;
    esac
    local secret
    secret="$(env_value INTAKE_SECRET)"
    [ "${#secret}" -ge 32 ] || problem "INTAKE_SECRET أقصر من 32 حرفًا أو فارغ."
    case "$(env_value APP_URL)" in
      http://127.0.0.1*|http://localhost*) ;;   # تجربة محلية
      https://?*) expect SESSION_SECURE_COOKIE true ;;
      *) problem "APP_URL في .env يجب أن يبدأ بـ https://" ;;
    esac
}

php_ok() { "$1" -r "exit(version_compare(PHP_VERSION, '$MIN_PHP', '>=') ? 0 : 1);" 2>/dev/null; }

check_php() {
    local candidate configured missing="" ext
    configured="$(setting DEPLOY_PHP_BIN)"
    for candidate in ${configured:-php /opt/alt/php85/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php8.4}; do
        if command -v "$candidate" >/dev/null 2>&1 && php_ok "$candidate"; then
            PHP="$(command -v "$candidate")"
            break
        fi
    done
    [ -n "$PHP" ] || { problem "لم أجد PHP $MIN_PHP فأحدث. اضبط DEPLOY_PHP_BIN في .env."; return 0; }
    for ext in "${EXTENSIONS[@]}"; do
        "$PHP" -r "exit(extension_loaded('$ext') ? 0 : 1);" || missing="$missing $ext"
    done
    [ -z "$missing" ] || problem "امتدادات PHP ناقصة:$missing"
    # المهام المجدولة وcomposer تحتاجها، وغيابها لا يظهر إلا صمتًا.
    "$PHP" -r "exit(function_exists('proc_open') ? 0 : 1);" || problem "دالة proc_open معطلة في PHP سطر الأوامر."
    [ -n "$missing" ] || ok "PHP $("$PHP" -r 'echo PHP_VERSION;') بكل الامتدادات"
}

check_tools() {
    local tool
    COMPOSER="$(setting DEPLOY_COMPOSER_BIN)"
    COMPOSER="$(command -v "${COMPOSER:-composer2}" || command -v composer || true)"
    [ -n "$COMPOSER" ] || problem "لم أجد composer. اضبط DEPLOY_COMPOSER_BIN في .env."
    for tool in curl rsync git gzip; do
        command -v "$tool" >/dev/null 2>&1 || problem "$tool غير موجود على الخادم."
    done
    command -v mysqldump >/dev/null 2>&1 || command -v mariadb-dump >/dev/null 2>&1 \
        || problem "mysqldump غير موجود على الخادم."
}

# كلمة مرور القاعدة في ملف مؤقت مقفل، لا في سطر الأوامر حيث يراها غيرنا.
check_database() {
    local client
    db_conf="$(mktemp)"
    chmod 600 "$db_conf"
    printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword="%s"\n' \
        "$(setting DB_HOST localhost)" "$(setting DB_PORT 3306)" "$(env_value DB_USERNAME)" \
        "$(env_value DB_PASSWORD | sed 's/\\/\\\\/g')" > "$db_conf"
    client="$(command -v mysql || command -v mariadb || true)"
    [ -n "$client" ] || return 0
    if "$client" --defaults-extra-file="$db_conf" -e 'SELECT 1' "$(env_value DB_DATABASE)" >/dev/null 2>&1; then
        ok "قاعدة البيانات تقبل الاتصال"
    else
        problem "تعذّر الاتصال بقاعدة البيانات. راجع DB_DATABASE وDB_USERNAME وDB_PASSWORD وDB_HOST."
    fi
}

# النطاق يعرض current/public عبر رابط رمزي، وإلا فلا يصل الإصدار إلى أحد.
check_docroot() {
    local docroot
    docroot="$(setting DEPLOY_DOCROOT "$HOME/domains/wesalinnovation.sa/public_html/portal")"
    if [ "$(readlink "$docroot" 2>/dev/null || true)" = "$CURRENT/public" ]; then
        DOCROOT_LINKED=1
        ok "مجلد النطاق مربوط بالإصدار الحالي"
    else
        problem "مجلد النطاق $docroot لم يُربط بـ $CURRENT/public (DEPLOY.md، الخطوة ٣)."
    fi
}

check_handler() {
    PHP_HANDLER="$(setting DEPLOY_PHP_HANDLER)"
    case "$PHP_HANDLER" in
      ''|application/x-httpd-*) ;;
      *) problem "DEPLOY_PHP_HANDLER يجب أن يبدأ بـ application/x-httpd- (مثل application/x-httpd-alt-php84)." ;;
    esac
}

# إصدار PHP الذي يشغّل النطاق غير إصدار سطر الأوامر، فيُسأل النطاق نفسه قبل أي تغيير.
check_web_php() {
    local url web
    url="$(env_value APP_URL)"
    [ "$DOCROOT_LINKED" -eq 1 ] && [ -n "$url" ] && [ -n "$PHP" ] || return 0
    # قبل أول نشر لا مجلد يُعرض. ورابط مؤقت يبقى في ذاكرة PHP فيخدم مجلدًا محذوفًا.
    if [ ! -d "$CURRENT/public" ]; then
        printf '  إصدار PHP الذي يشغّل النطاق يُعرف بعد أول نشر.\n'
        return 0
    fi
    # مجلد الفحص يرث معالج الإصدار العامل. إن أُزيل المعالج من ‎.env فلا يمثل الفحص
    # الإصدار الجديد، ولا يمنع النشر الذي يزيله. يتحقق منه التحقق بعد التبديل.
    if [ -z "$PHP_HANDLER" ] && grep -q '^AddHandler ' "$CURRENT/public/.htaccess" 2>/dev/null; then
        printf '  أُزيل DEPLOY_PHP_HANDLER، فيُعرف إصدار PHP للنطاق بعد النشر.\n'
        return 0
    fi
    probe_dir="$CURRENT/public/wesal-probe-$$-$RANDOM"
    mkdir "$probe_dir"
    [ -z "$PHP_HANDLER" ] || printf 'AddHandler %s .php\n' "$PHP_HANDLER" > "$probe_dir/.htaccess"
    printf '<?php echo PHP_VERSION;\n' > "$probe_dir/index.php"
    web="$(curl -s --max-time 20 "$url/${probe_dir##*/}/index.php" || true)"
    remove_probe
    judge_web_php "$web" "$url"
}

judge_web_php() {
    if [ "${1:0:5}" = '<?php' ]; then
        problem "النطاق يعرض ملفات PHP نصًا بلا تشغيل. راجع DEPLOY_PHP_HANDLER."
    elif ! printf '%s' "$1" | grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+'; then
        problem "لم يرد $2 على ملف الفحص. تأكد من النطاق الفرعي وشهادة SSL في hPanel."
    elif "$PHP" -r 'exit(version_compare($argv[1], $argv[2], ">=") ? 0 : 1);' -- "$1" "$MIN_PHP"; then
        ok "النطاق يعمل بـ PHP $1"
    else
        problem "النطاق يعمل بـ PHP $1 ويلزم $MIN_PHP فأحدث. اضبط DEPLOY_PHP_HANDLER (DEPLOY.md، الخطوة ٤)."
    fi
}

checks() {
    say "١/٥ فحص الخادم"
    [ -f "$SRC/artisan" ] || die "لا يوجد تطبيق البوابة في: $SRC"
    case "$BASE" in
      *portal*) ;;
      *) die "الوجهة لا تخص البوابة، فرُفض النشر: $BASE" ;;
    esac
    check_env
    check_php
    check_tools
    [ ! -f "$SHARED/.env" ] || check_database
    check_docroot
    check_handler
    check_web_php
}

# composer ملف PHP في الغالب، فيُشغَّل بالإصدار المختار لا بما يقع في المسار.
run_composer() {
    # يُستدعى داخل صدفة فرعية، فالتعديل لا يتسرب.
    PATH="$(dirname "$PHP"):$PATH"
    if head -n 1 "$COMPOSER" 2>/dev/null | grep -q php; then
        "$PHP" "$COMPOSER" "$@"
    else
        "$COMPOSER" "$@"
    fi
}

set_handler() {
    [ -n "$PHP_HANDLER" ] || return 0
    local htaccess="$release/public/.htaccess"
    { printf 'AddHandler %s .php .php8 .phtml\n\n' "$PHP_HANDLER"; cat "$htaccess"; } > "$htaccess.new"
    mv "$htaccess.new" "$htaccess"
}

build() {
    say "٢/٥ بناء الإصدار"
    release="$RELEASES/$(date +%Y%m%d-%H%M%S)"
    mkdir -p "$RELEASES" "$SHARED/storage"
    chmod 700 "$SHARED"
    rsync -a --ignore-existing --include='*/' --include='.gitignore' --exclude='*' "$SRC/storage/" "$SHARED/storage/"
    mkdir -p "$SHARED/storage/app/private/offers"
    rsync -a --exclude=/.env --exclude=/storage/ --exclude=/vendor/ --exclude=/tests/ \
        --exclude=/database/database.sqlite "$SRC/" "$release/"
    ln -s "$SHARED/.env" "$release/.env"
    ln -s "$SHARED/storage" "$release/storage"
    (cd "$release" && run_composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress) \
        || die "فشل composer install، والإصدار الحالي لم يُمس."
    "$PHP" "$release/artisan" --version >/dev/null || die "الإصدار الجديد لا يقلع، والإصدار الحالي لم يُمس."
    # الصفحات والمسارات تُجهَّز داخل الإصدار الجديد والبوابة تعمل بالإصدار السابق.
    local step
    for step in config:cache route:cache view:cache event:cache; do
        "$PHP" "$release/artisan" "$step" --no-interaction >/dev/null || die "فشل $step، والإصدار الحالي لم يُمس."
    done
    set_handler
    ok "الإصدار جاهز: ${release##*/}"
}

backup() {
    say "٣/٥ نسخة احتياطية لقاعدة البيانات"
    local dumper dump
    dumper="$(command -v mysqldump || command -v mariadb-dump)"
    mkdir -p "$BACKUPS"
    chmod 700 "$BACKUPS"
    dump="$BACKUPS/db-${release##*/}.sql.gz"
    "$dumper" --defaults-extra-file="$db_conf" --single-transaction --quick --no-tablespaces \
        "$(env_value DB_DATABASE)" | gzip > "$dump" \
        || { rm -f "$dump"; die "فشل النسخ الاحتياطي، فأُلغي النشر قبل الترحيل."; }
    ok "$dump"
}

point_current() {
    ln -sfn "$1" "$BASE/current.new"
    mv -Tf "$BASE/current.new" "$CURRENT"
}

# البوابة لا تُغلق إلا لترحيل لا يعمل معه الإصدار السابق. والترحيل الذي يضيف ولا
# يغيّر يُكتب فيه: «نشر بلا إغلاق». وما لم يُكتب فيه ذلك يُغلق البوابة أثناء تنفيذه.
needs_closing() {
    local pending file
    pending="$("$PHP" "$release/artisan" migrate:status --pending --no-interaction --no-ansi)" \
        || die "تعذرت قراءة حالة الترحيلات، والإصدار الحالي لم يُمس."
    for file in "$release"/database/migrations/*.php; do
        case "$pending" in
          *"$(basename "$file" .php)"*) grep -q '^// نشر بلا إغلاق' "$file" || return 0 ;;
        esac
    done
    return 1
}

switch_release() {
    say "٤/٥ الترحيل والتبديل"
    previous="$(readlink "$CURRENT" 2>/dev/null || true)"
    # بوابة بقيت مغلقة من نشر سابق فشل تُفتح مع هذا النشر.
    [ ! -e "$SHARED/storage/framework/down" ] || IN_MAINTENANCE=1
    if [ -n "$previous" ] && needs_closing; then
        "$PHP" "$CURRENT/artisan" down --retry=15 >/dev/null || die "تعذر إغلاق البوابة قبل الترحيل، والإصدار الحالي لم يُمس."
        IN_MAINTENANCE=1
        ok "البوابة مغلقة مؤقتًا أثناء تغيير قاعدة البيانات"
    fi
    "$PHP" "$release/artisan" migrate --force --no-interaction \
        || die "فشل الترحيل، والإصدار السابق ما زال الحالي. نسخة القاعدة في $BACKUPS"
    # قبل التبديل: انقطاع أثناءه لا يحذف إصدارًا صار هو الحالي.
    SWITCHED=1
    point_current "$release"
    [ "$IN_MAINTENANCE" -eq 0 ] || "$PHP" "$CURRENT/artisan" up >/dev/null
    IN_MAINTENANCE=0
    ok "الإصدار الحالي: ${release##*/}"
}

# سبب شائع لفشل أول نشر، يظهر في جسم الرد.
web_hint() {
    case "$1" in
      *'<?php'*) printf '. النطاق يعرض ملفات PHP نصًا، فقيمة DEPLOY_PHP_HANDLER غير صحيحة' ;;
      *'Composer detected issues'*) printf '. النطاق يعمل بإصدار PHP قديم، فاضبط DEPLOY_PHP_HANDLER' ;;
    esac
}

# الإصدار الجديد لا يرد: يعود السابق. ولا يُحذف الجديد، فقد تبقى عمليات PHP تحفظ
# مساره دقيقتين. الترحيلات تبقى.
roll_back() {
    [ -n "$previous" ] || die "$1. لا إصدار سابق للرجوع إليه. راجع $SHARED/storage/logs"
    point_current "$previous"
    die "$1. رجعت إلى الإصدار السابق، ونسخة القاعدة قبل الترحيل في $BACKUPS"
}

# الرمز 200 وحده لا يكفي: معالج PHP خاطئ يعرض الملف نصًا بالرمز نفسه.
probe_page() {
    local reply code body
    reply="$(curl -s --max-time 20 -w '\n%{http_code}' "$1" || true)"
    code="${reply##*$'\n'}"
    body="${reply%$'\n'*}"
    [ "$code" = "200" ] || roll_back "$1 يرد ${code:-000} لا 200$(web_hint "$body")"
    case "$body" in
      *"$2"*) ;;
      *) roll_back "$1 لا يعرض صفحة البوابة$(web_hint "$body")" ;;
    esac
}

# يُحذف القديم بعد نشر ناجح وحده: إعادة المحاولة بعد فشل لا تطرد آخر نسخة سليمة.
prune() {
    local old
    ls -1dt "$RELEASES"/*/ | tail -n +$((KEEP_RELEASES + 1)) | while read -r old; do
        old="${old%/}"
        [ "$old" = "$release" ] || [ "$old" = "$previous" ] || rm -rf "$old"
    done
    ls -1t "$BACKUPS"/db-*.sql.gz | tail -n +$((KEEP_BACKUPS + 1)) | while read -r old; do
        find "$old" -mtime +30 -delete
    done
}

verify() {
    say "٥/٥ التحقق"
    local url
    url="$(env_value APP_URL)"
    probe_page "$url/up" 'Application up'
    ok "/up يرد 200"
    probe_page "$url/login" '<form'
    ok "/login يرد 200"
    prune
    say "تم نشر البوابة."
    [ -z "$previous" ] || printf 'للتراجع: ln -sfn %s %s\n' "$previous" "$CURRENT"
}

checks
if [ "$CHECK_ONLY" -eq 1 ]; then
    [ "$PROBLEMS" -eq 0 ] && { say "الخادم جاهز للنشر."; exit 0; }
    say "عوائق تمنع النشر: $PROBLEMS"
    exit 1
fi
build
backup
switch_release
verify
