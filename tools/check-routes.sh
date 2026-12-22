#!/usr/bin/env bash
#
# وصال: فحص قواعد .htaccess الجذر على Apache حقيقي، قبل التبديل وبعده.
#
#   bash tools/check-routes.sh
#
# يبني مجلداً مؤقتاً فيه .htaccess المستودع نفسه وصفحات بديلة، ويشغّل Apache على
# منفذ محلي خاص، ثم يفحص كل رابط: الروابط الثابتة (/chat و/login)، وتحويل
# corporate.html، وحالة «قبل التبديل» (بلا ملف .switch)، وحالة «بعد التبديل»
# (بوجوده): الجذر، وروابط الدعوة وإعادة التعيين والاستبيانات القديمة، وخرائط
# الموقع، والفهرسة. ويفحص حالة الإغلاق مع التبديل معاً (.soon و.switch): المضيف الرئيسي
# مفتوح بصفحة الشركة ونماذجها وواجهتها، وبقية المضيفات (mahfal. وjudges. وhello. وغيرها)
# ما زالت 503، وchat. يعمل، وروابط الدعوة القديمة تحوَّل إليه. يفحص أيضاً أن الأسطر
# الحالية (www وhttps ومنع تنفيذ المرفوعات وأنواع MIME) لم تتأثر. لا يمس الإنتاج ولا
# يحتاج قاعدة بيانات ولا PHP.
#
# يحتاج Apache 2.4 (apache2 أو httpd) وcurl. خرج 0 نجاح، 1 فشل فحص، 2 بيئة ناقصة.
# مع LiteSpeed (استضافة Hostinger) السلوك مكافئ لكنه لا يُفحص هنا: كرّر الفحص
# اليدوي بعد النشر بالأمر نفسه على النطاق الحقيقي: bash tools/check-routes.sh --live
# (الحالة الحالية: المضيف الرئيسي مفتوح وغيره «قريبًا»). وبعد فتح كل المضيفات:
# WESAL_LIVE_PHASE=full bash tools/check-routes.sh --live

set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LIVE=0
[ "${1:-}" = "--live" ] && LIVE=1

pass=0; fail=0
ok()  { pass=$((pass + 1)); printf '  \033[32m✓\033[0m %s\n' "$1"; }
bad() { fail=$((fail + 1)); printf '  \033[31m✗\033[0m %s\n      المتوقع: %s\n      الفعلي:  %s\n' "$1" "$2" "$3"; }
say() { printf '\n\033[1m%s\033[0m\n' "$*"; }

# ------------------------------------------------------------- الوضع الحي
# على النطاق الحقيقي: فحص قراءة فقط. المرحلة الافتراضية «interim»: المضيف الرئيسي
# مفتوح (.soon و.switch معاً) وبقية المضيفات «قريبًا». المرحلة «full»: بعد رفع .soon.
if [ "$LIVE" -eq 1 ]; then
    APEX="${WESAL_APEX:-wesalinnovation.sa}"
    PHASE="${WESAL_LIVE_PHASE:-interim}"
    say "فحص حي على https://$APEX (قراءة فقط، المرحلة: $PHASE)"
    code() { curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$1"; }
    loc()  { curl -s -o /dev/null -w '%{redirect_url}' --max-time 20 "$1"; }
    chk()  { [ "$(code "$2")" = "$3" ] && ok "$1" || bad "$1" "$3" "$(code "$2")"; }
    c="$(code "https://$APEX/api/auth.php")"
    [ "$c" != "000" ] && [ "$c" != "500" ] && ok "الواجهة البرمجية ترد ($c)" || bad "الواجهة البرمجية" "غير 000 و500" "$c"
    if [ "$PHASE" = "interim" ]; then
        for p in / /en/ /request/ /consult/ /contact/ /track/ /en/request/ /homepage/assets/home.css /robots.txt /sitemap.xml; do
            chk "$p مفتوح على المضيف الرئيسي" "https://$APEX$p" 200
        done
        for p in /request/ /consult/ /track/ /en/request/ /en/consult/ /en/track/; do
            h="$(curl -s -o /dev/null -D - --max-time 20 "https://$APEX$p" | tr -d '\r' | grep -i '^x-robots-tag:' | head -1 | cut -d' ' -f2-)"
            [ "$h" = "noindex" ] && ok "$p بترويسة X-Robots-Tag: noindex" || bad "$p بلا فهرسة" "noindex" "${h:-لا ترويسة}"
        done
        for p in /track/ /en/track/; do
            hd="$(curl -s -o /dev/null -D - --max-time 20 "https://$APEX$p" | tr -d '\r')"
            grep -qi '^cache-control: no-store' <<<"$hd" && ok "$p بترويسة no-store" || bad "$p بلا تخزين" "no-store" "$(grep -i '^cache-control:' <<<"$hd" | head -1)"
            grep -qi '^referrer-policy: no-referrer' <<<"$hd" && ok "$p بترويسة no-referrer" || bad "$p بلا Referer" "no-referrer" "$(grep -i '^referrer-policy:' <<<"$hd" | head -1)"
        done
        j="$(curl -s --max-time 20 "https://$APEX/api/company.php?action=slots")"
        printf '%s' "$j" | php -r 'exit(json_decode(stream_get_contents(STDIN)) === null ? 1 : 0);' 2>/dev/null \
            && ok "api/company.php?action=slots يردّ JSON" || bad "api/company.php?action=slots" "JSON صالح" "$(printf '%s' "$j" | head -c 80)"
        l="$(loc "https://$APEX/chat")"
        [ "$l" = "https://chat.$APEX/" ] && ok "/chat يحوّل إلى chat." || bad "/chat" "https://chat.$APEX/" "${l:-لا تحويل}"
        for h in mahfal judges hello; do
            chk "$h.$APEX ما زال «قريبًا»" "https://$h.$APEX/" 503
        done
        chk "/login ما زال «قريبًا» على المضيف الرئيسي" "https://$APEX/login" 503
    else
        for p in chat login corporate.html; do
            l="$(loc "https://$APEX/$p")"
            [ -n "$l" ] && ok "/$p يحوّل إلى $l" || bad "/$p" "تحويل" "لا تحويل"
        done
        c="$(code "https://$APEX/homepage/")"
        [ "$c" = "302" ] && ok "/homepage/ يحوَّل إلى الجذر" || bad "/homepage/" "302" "$c"
    fi
    [ "$fail" -eq 0 ] && { printf '\n\033[32mنجح الفحص الحي (%d)\033[0m\n' "$pass"; exit 0; }
    printf '\n\033[31mفشل %d من %d\033[0m\n' "$fail" "$((pass + fail))"; exit 1
fi

# ------------------------------------------------------------- تجهيز Apache
APACHE="$(command -v apache2 || command -v httpd || true)"
[ -n "$APACHE" ] || { echo "Apache غير مثبت (apache2 أو httpd). ثبّته أو شغّل: bash tools/check-routes.sh --live بعد النشر." >&2; exit 2; }
command -v curl >/dev/null || { echo "curl غير مثبت." >&2; exit 2; }

MODDIR=""
for d in /usr/lib/apache2/modules /usr/lib64/httpd/modules /usr/lib/httpd/modules /usr/local/apache2/modules /opt/homebrew/lib/httpd/modules; do
    [ -d "$d" ] && { MODDIR="$d"; break; }
done
[ -n "$MODDIR" ] || { echo "لم أجد مجلد وحدات Apache." >&2; exit 2; }

TMP="$(mktemp -d)"
PORT="${WESAL_TEST_PORT:-$((20000 + RANDOM % 20000))}"
stop() { [ -f "$TMP/apache.pid" ] && kill "$(cat "$TMP/apache.pid")" 2>/dev/null; sleep 0.3; rm -rf "$TMP"; }
trap stop EXIT

DOCS="$TMP/htdocs"
mkdir -p "$DOCS/homepage" "$DOCS/api" "$DOCS/uploads" "$DOCS/assets" "$DOCS/workspace/build"
cp "$ROOT/.htaccess" "$DOCS/.htaccess"
for f in sitemap.xml sitemap-home.xml sitemap-chat.xml robots.txt robots-chat.txt; do
    [ -f "$ROOT/$f" ] && cp "$ROOT/$f" "$DOCS/$f"
done
echo "CHAT-APP"          > "$DOCS/index.html"
echo "HOMEPAGE"          > "$DOCS/homepage/index.html"
echo "OLD-CORPORATE"     > "$DOCS/corporate.html"
echo "LOGIN-PAGE"        > "$DOCS/login.html"
echo "HELLO-PAGE"        > "$DOCS/hello.html"
echo "WALL-PAGE"         > "$DOCS/hello-wall.html"
echo "SURVEY"            > "$DOCS/survey.html"
echo "INVITE-STUB"       > "$DOCS/api/invite-redeem.php"
echo "AUTH-STUB"         > "$DOCS/api/auth.php"
echo "SHELL"             > "$DOCS/uploads/x.php"
echo "LOGO"              > "$DOCS/assets/logo.webp"
echo "LOGO"              > "$DOCS/assets/logo-color.png"
# صفحة الشركة وصفحاتها وأصولها وواجهتها (بدائل: المحتوى الحقيقي في homepage/)
mkdir -p "$DOCS/homepage/assets" "$DOCS/homepage/en" "$DOCS/fonts" "$DOCS/partners"
for pg in request consult contact track; do
    mkdir -p "$DOCS/homepage/$pg" "$DOCS/homepage/en/$pg"
    echo "HP-$pg-AR" > "$DOCS/homepage/$pg/index.html"
    echo "HP-$pg-EN" > "$DOCS/homepage/en/$pg/index.html"
done
echo "HP-EN-HOME"        > "$DOCS/homepage/en/index.html"
echo "HP-CSS"            > "$DOCS/homepage/assets/home.css"
echo "FONT"              > "$DOCS/fonts/thmanyahsans-Regular.woff2"
echo "PARTNER"           > "$DOCS/partners/kscdr.png"
echo "OG"                > "$DOCS/og-cover.png"
echo '{"ok":true,"slots":[]}' > "$DOCS/api/company.php"
echo "TICKETS-STUB"      > "$DOCS/api/tickets.php"
echo "STAFF-REQUESTS"    > "$DOCS/staff-requests.html"
echo "TICKET-PAGE"       > "$DOCS/ticket.html"
# أسئلة التحكيم الداخلية: الصفحة وبياناتها وملفا PDF الجاهزان
echo "JUDGES-PAGE"       > "$DOCS/judges.html"
echo "DATA"              > "$DOCS/assets/judges-data.js"
echo "{}"               > "$DOCS/assets/judges-pdf.json"
printf '%%PDF-1.4 stub' | tee "$DOCS/assets/judges-qa-ar.pdf" > "$DOCS/assets/judges-qa-en.pdf"
# مساحة العمل: .htaccess التطبيق نفسه ومتحكم أمامي بديل (يقدّم رداً نصياً)
cp "$ROOT/workspace/public/.htaccess" "$DOCS/workspace/.htaccess"
echo "WS-FRONT"          > "$DOCS/workspace/index.php"
echo "WS-ASSET"          > "$DOCS/workspace/build/app.js"
chmod -R a+rX "$TMP"

RUNUSER=""
if [ "$(id -u)" -eq 0 ]; then
    for u in www-data apache nobody; do id "$u" >/dev/null 2>&1 && { RUNUSER="$u"; break; }; done
    [ -n "$RUNUSER" ] || { echo "لا مستخدم لتشغيل Apache بدل root." >&2; exit 2; }
fi

mods=""
for m in mpm_prefork unixd authz_core authz_host dir mime rewrite headers expires deflate filter setenvif env alias log_config; do
    [ -f "$MODDIR/mod_$m.so" ] && mods+="LoadModule ${m}_module $MODDIR/mod_$m.so"$'\n'
done

cat > "$TMP/httpd.conf" <<EOF
ServerRoot "$TMP"
PidFile "$TMP/apache.pid"
Listen 127.0.0.1:$PORT
ServerName localhost
ErrorLog "$TMP/error.log"
LogLevel warn
${RUNUSER:+User $RUNUSER
Group $RUNUSER}
$mods
TypesConfig /etc/mime.types
DocumentRoot "$DOCS"
<Directory "$DOCS">
    AllowOverride All
    Require all granted
</Directory>
EOF

if ! "$APACHE" -f "$TMP/httpd.conf" -t >"$TMP/conftest.log" 2>&1; then
    echo "إعداد Apache التجريبي لم يمر:" >&2; cat "$TMP/conftest.log" >&2; exit 2
fi
"$APACHE" -f "$TMP/httpd.conf" -k start >"$TMP/start.log" 2>&1
for _ in $(seq 1 30); do
    curl -s -o /dev/null "http://127.0.0.1:$PORT/" && break
    sleep 0.2
done
curl -s -o /dev/null "http://127.0.0.1:$PORT/" || { echo "تعذّر تشغيل Apache:" >&2; cat "$TMP/start.log" "$TMP/error.log" >&2; exit 2; }

# ------------------------------------------------------------- أدوات الطلب
APEX="wesalinnovation.sa"; CHAT="chat.wesalinnovation.sa"
BASE="http://127.0.0.1:$PORT"

# curl HOST PATH [ترويسات إضافية...]: يطبع «الحالة|Location|الجسم»
hit() {
    local host="$1" path="$2"; shift 2
    curl -s -o "$TMP/body" -w '%{http_code}|%{redirect_url}' -H "Host: $host" -H 'X-Forwarded-Proto: https' "$@" "$BASE$path"
    printf '|%s' "$(tr -d '\n\0' < "$TMP/body" | head -c 6000)"
}
hdr() { curl -s -o /dev/null -D - -H "Host: $1" -H 'X-Forwarded-Proto: https' "$BASE$2" | tr -d '\r' | grep -i "^$3:" | head -1 | cut -d' ' -f2-; }
norm() { sed -E 's#^http://[^/]+##'; }   # تحويل نسبي يبنيه Apache بمنفذ الاختبار

# expect_redirect وصف host path الحالة الوجهة
expect_redirect() {
    local desc="$1" host="$2" path="$3" want_code="$4" want_loc="$5"
    local out code loc
    out="$(hit "$host" "$path")"; code="${out%%|*}"; loc="$(cut -d'|' -f2 <<<"$out" | norm)"
    if [ "$code" = "$want_code" ] && [ "$loc" = "$want_loc" ]; then ok "$desc"; else bad "$desc" "$want_code → $want_loc" "$code → $loc"; fi
}
# expect_body وصف host path نص_في_الجسم [الحالة]
expect_body() {
    local desc="$1" host="$2" path="$3" want="$4" want_code="${5:-200}"
    local out code body
    out="$(hit "$host" "$path")"; code="${out%%|*}"; body="$(cut -d'|' -f3- <<<"$out")"
    if [ "$code" = "$want_code" ] && [[ "$body" == *"$want"* ]]; then ok "$desc"; else bad "$desc" "$want_code وفي الجسم «$want»" "$code وفي الجسم «$body»"; fi
}
expect_code() {
    local desc="$1" host="$2" path="$3" want="$4"; shift 4
    local out code; out="$(hit "$host" "$path" "$@")"; code="${out%%|*}"
    [ "$code" = "$want" ] && ok "$desc" || bad "$desc" "$want" "$code"
}

# ------------------------------------------------------------- قبل التبديل
rm -f "$DOCS/.switch"
say "قبل التبديل (بلا ملف .switch): لا تغيير على ما يراه الزوار اليوم"
expect_body    "الجذر على النطاق الرئيسي هو المحادثة"                "$APEX" "/"                         "CHAT-APP"
expect_body    "الجذر على chat. هو المحادثة أيضاً"                    "$CHAT" "/"                         "CHAT-APP"
expect_body    "/homepage/ يعرض صفحة الشركة"                         "$APEX" "/homepage/"                "HOMEPAGE"
expect_redirect "/chat يعود إلى الجذر"                               "$APEX" "/chat"                     302 "/"
expect_redirect "/chat/ بشرطة مائلة كذلك"                            "$APEX" "/chat/"                    302 "/"
expect_body    "/login يعرض شاشة الدخول الموحدة على النطاق الرئيسي"      "$APEX" "/login"                    "LOGIN-PAGE"
expect_body    "وعلى chat. كذلك"                                      "$CHAT" "/login"                    "LOGIN-PAGE"
expect_body    "وبشرطة مائلة"                                         "$APEX" "/login/"                   "LOGIN-PAGE"
expect_body    "ومع وجهة العودة next في الاستعلام"                    "$APEX" "/login?next=%2Fworkspace%2F" "LOGIN-PAGE"
expect_body    "/hello يعرض صفحة جناح الهاكاثون على النطاق الرئيسي"    "$APEX" "/hello"                    "HELLO-PAGE"
expect_body    "وعلى chat. كذلك"                                      "$CHAT" "/hello"                    "HELLO-PAGE"
expect_body    "وبشرطة مائلة"                                         "$APEX" "/hello/"                   "HELLO-PAGE"
expect_body    "/hello/wall يعرض شاشة الجناح"                         "$APEX" "/hello/wall"               "WALL-PAGE"
expect_body    "وبشرطة مائلة"                                         "$APEX" "/hello/wall/"              "WALL-PAGE"
h="$(hdr "$APEX" "/hello-wall.html" x-robots-tag)"
[ "$h" = "noindex, nofollow, noarchive" ] && ok "شاشة الجناح بلا فهرسة ولا أرشفة" || bad "شاشة الجناح بلا فهرسة" "noindex, nofollow, noarchive" "${h:-لا ترويسة}"
h="$(hdr "$APEX" "/hello.html" x-robots-tag)"
[ -z "$h" ] && ok "صفحة الجناح للزوار بلا noindex" || bad "صفحة الجناح للزوار بلا noindex" "لا ترويسة" "$h"
expect_redirect "corporate.html يحوّل إلى /homepage/ تحويلاً دائماً" "$APEX" "/corporate.html"           301 "/homepage/"
expect_code    "رابط الدعوة والقيم في الجذر تبقى للمحادثة (بلا تحويل)" "$APEX" "/?invite=abc123"          200
expect_code    "رابط إعادة التعيين في الجذر يبقى للمحادثة"             "$APEX" "/?reset=abc123"           200
expect_body    "/invite/{40} ما زال يصل api/invite-redeem.php"        "$APEX" "/invite/$(printf 'a%.0s' $(seq 1 40))" "INVITE-STUB"
expect_body    "survey.html على الجذر يعمل"                           "$APEX" "/survey.html?s=tok"        "SURVEY"
h="$(hdr "$CHAT" "/" x-robots-tag)"
[ "$h" = "noindex, nofollow" ] && ok "chat. قبل التبديل بترويسة noindex" || bad "chat. بلا فهرسة قبل التبديل" "noindex, nofollow" "${h:-لا ترويسة}"
h="$(hdr "$APEX" "/" x-robots-tag)"
[ -z "$h" ] && ok "النطاق الرئيسي بلا noindex" || bad "النطاق الرئيسي بلا noindex" "لا ترويسة" "$h"
expect_body    "sitemap.xml للنطاق الرئيسي فيه /homepage/"            "$APEX" "/sitemap.xml"              "/homepage/"
expect_body    "robots.txt واحد للنطاقين قبل التبديل"                  "$CHAT" "/robots.txt"               "Sitemap: https://wesalinnovation.sa/sitemap.xml"

say "الأسطر الحالية لم تتأثر"
expect_redirect "www يحوّل إلى النطاق الرئيسي"                       "www.$APEX" "/chat"                 301 "https://$APEX/chat"
out="$(curl -s -o /dev/null -w '%{http_code}|%{redirect_url}' -H "Host: $APEX" "$BASE/x")"
[ "${out%%|*}" = "301" ] && [[ "${out#*|}" == https://$APEX/x ]] && ok "http يحوّل إلى https" || bad "http يحوّل إلى https" "301 → https://$APEX/x" "$out"
expect_code    "تنفيذ سكربت داخل uploads/ محجوب"                     "$APEX" "/uploads/x.php"            403
h="$(hdr "$APEX" "/" x-frame-options)"
[ "$h" = "SAMEORIGIN" ] && ok "ترويسة X-Frame-Options باقية" || bad "X-Frame-Options" "SAMEORIGIN" "${h:-لا ترويسة}"
h="$(hdr "$APEX" "/assets/logo.webp" content-type)"
[[ "$h" == image/webp* ]] && ok "نوع MIME لـ webp باقٍ" || bad "نوع MIME لـ webp" "image/webp" "${h:-لا ترويسة}"

# غياب شاشة الدخول الجديدة عن الخادم: يبقى الدخول القديم في المحادثة بدل رابط منقطع، بعلامة # سليمة (لا %23)
mv "$DOCS/login.html" "$DOCS/login.off"
expect_redirect "/login بلا الشاشة الجديدة يفتح دخول المحادثة"        "$APEX" "/login"                    302 "/#login"
: > "$DOCS/.switch"
expect_redirect "وبعد التبديل يفتحه على chat. بعلامة # سليمة"          "$APEX" "/login"                    302 "https://$CHAT/#login"
rm -f "$DOCS/.switch"
mv "$DOCS/login.off" "$DOCS/login.html"

# حماية رابط corporate.html لو غابت الصفحة الجديدة عن الخادم
mv "$DOCS/homepage/index.html" "$DOCS/homepage/index.off"
expect_body    "corporate.html لا يُحوَّل إن غابت /homepage/"        "$APEX" "/corporate.html"           "OLD-CORPORATE"
mv "$DOCS/homepage/index.off" "$DOCS/homepage/index.html"

# ------------------------------------------------------------- مساحة العمل تحت /workspace
say "مساحة العمل على wesalinnovation.sa/workspace (.htaccess التطبيق نفسه)"
expect_body    "المسار يصل المتحكم الأمامي"                           "$APEX" "/workspace/login"          "WS-FRONT"
expect_body    "وعلى النطاق الفرعي القديم كذلك"                        "workspace.$APEX" "/workspace/login" "WS-FRONT"
expect_body    "الملفات الثابتة تُقدَّم مباشرة"                         "$APEX" "/workspace/build/app.js"   "WS-ASSET"
expect_redirect "www يحوّل إلى النطاق الرئيسي بمسار مساحة العمل"        "www.$APEX" "/workspace/login"      301 "https://$APEX/workspace/login"
out="$(curl -s -o /dev/null -w '%{http_code}|%{redirect_url}' -H "Host: $APEX" "$BASE/workspace/login")"
[ "${out%%|*}" = "301" ] && [[ "${out#*|}" == https://$APEX/workspace/login ]] && ok "http يحوّل إلى https" || bad "http في مساحة العمل يحوّل إلى https" "301 → https://$APEX/workspace/login" "$out"
expect_redirect "الشرطة المائلة الأخيرة تُزال"                          "$APEX" "/workspace/verify/"        301 "/workspace/verify"
h="$(hdr "$APEX" "/workspace/login" content-security-policy)"
[[ "$h" == *"'unsafe-eval'"* ]] && ok "سياسة مساحة العمل تسمح بـ unsafe-eval (Alpine)" || bad "سياسة مساحة العمل" "فيها 'unsafe-eval'" "${h:-لا ترويسة}"
h="$(hdr "$APEX" "/" content-security-policy)"
[[ "$h" != *"'unsafe-eval'"* ]] && ok "وسياسة بقية الموقع لا تتسع لها" || bad "سياسة الجذر" "بلا 'unsafe-eval'" "$h"
h="$(hdr "$APEX" "/workspace/login" permissions-policy)"
[[ "$h" != *"microphone=(self)"* ]] && ok "سياسة الأذونات في مساحة العمل بلا ميكروفون" || bad "سياسة الأذونات في مساحة العمل" "بلا microphone=(self)" "$h"
h="$(hdr "$APEX" "/" permissions-policy)"
[[ "$h" == *"microphone=(self)"* ]] && ok "والمحادثة تحتفظ بميكروفونها" || bad "سياسة أذونات الجذر" "microphone=(self)" "$h"

# ------------------------------------------------------------- أسئلة التحكيم
say "أسئلة التحكيم: الصفحة وبياناتها وملفا PDF"
expect_body    "/judges يعرض الصفحة بلا تحويل"                       "$APEX" "/judges"                   "JUDGES-PAGE"
for f in /judges.html /assets/judges-data.js /assets/judges-pdf.json /assets/judges-qa-ar.pdf /assets/judges-qa-en.pdf; do
    h="$(hdr "$APEX" "$f" x-robots-tag)"
    [ "$h" = "noindex, nofollow, noarchive" ] && ok "$f بلا فهرسة" || bad "$f بلا فهرسة" "noindex, nofollow, noarchive" "${h:-لا ترويسة}"
done
for f in /assets/judges-qa-ar.pdf /assets/judges-qa-en.pdf; do
    h="$(hdr "$APEX" "$f" content-type)"
    [ "$h" = "application/pdf" ] && ok "$f يُقدَّم PDF" || bad "$f نوع المحتوى" "application/pdf" "${h:-لا ترويسة}"
    h="$(hdr "$APEX" "$f" cache-control)"
    [[ "$h" == *no-cache* ]] && ok "$f يُعاد التحقق منه في كل طلب" || bad "$f لا يبقى قديماً في المتصفح" "no-cache" "${h:-لا ترويسة}"
done
h="$(hdr "$APEX" "/assets/judges-data.js" cache-control)"
[[ "$h" != *no-cache* ]] && ok "بقية الأصول تبقى بتخزينها المعتاد" || bad "بقية الأصول" "بلا no-cache" "$h"

# ------------------------------------------------------------- الإغلاق المؤقت
: > "$DOCS/.soon"; echo "SOON-PAGE" > "$DOCS/soon.html"
say "أثناء الإغلاق (بوجود .soon): chat. مفتوح للمساعد وحده"
expect_body    "الجذر على النطاق الرئيسي مغلق"                        "$APEX" "/"                         "SOON-PAGE" 503
expect_body    "والدخول عليه مغلق"                                    "$APEX" "/login"                    "SOON-PAGE" 503
expect_body    "واسم يحوي chat. في وسطه لا يفتح الموقع"               "x.chat.$APEX" "/"                  "SOON-PAGE" 503
expect_body    "الجذر على chat. هو المحادثة"                          "$CHAT" "/"                         "CHAT-APP"
expect_body    "والدخول على chat. يعمل"                               "$CHAT" "/login"                    "LOGIN-PAGE"
expect_body    "والواجهة البرمجية على chat. تعمل"                     "$CHAT" "/api/invite-redeem.php"    "INVITE-STUB"
expect_body    "والدعوة على chat. تعمل"                               "$CHAT" "/invite/$(printf 'a%.0s' $(seq 1 40))" "INVITE-STUB"
expect_body    "والاستبيان على chat. يعمل"                            "$CHAT" "/survey.html?s=tok"        "SURVEY"
for p in /judges /judges.html /assets/judges-data.js /assets/judges-qa-ar.pdf /hello /hello/wall /hello-wall.html /homepage/ /corporate.html /partners/; do
    expect_body "$p يبقى مغلقاً على chat."                            "$CHAT" "$p"                        "SOON-PAGE" 503
done
h="$(hdr "$CHAT" "/" x-robots-tag)"
[ "$h" = "noindex, nofollow" ] && ok "chat. أثناء الإغلاق بلا فهرسة" || bad "chat. أثناء الإغلاق بلا فهرسة" "noindex, nofollow" "${h:-لا ترويسة}"
rm -f "$DOCS/.soon"

I40="$(printf 'b%.0s' $(seq 1 40))"
# ------------------------------------------------------------- الإغلاق مع التبديل
# الحالة الحالية في الإنتاج: .soon و.switch معاً. المضيف الرئيسي وحده مفتوح.
: > "$DOCS/.soon"; : > "$DOCS/.switch"; echo "SOON-PAGE" > "$DOCS/soon.html"
say "الإغلاق مع التبديل (.soon و.switch): المضيف الرئيسي مفتوح وغيره «قريبًا»"
expect_body    "الجذر صفحة الشركة"                                   "$APEX" "/"                         "HOMEPAGE"
expect_body    "الجذر على www يحوَّل أولاً ثم يفتح (تحويل 301)"        "www.$APEX" "/"                     "" 301
expect_body    "/en/ صفحة الشركة الإنجليزية"                          "$APEX" "/en/"                      "HP-EN-HOME"
expect_redirect "/en بلا شرطة مائلة يحوَّل إلى /en/"                  "$APEX" "/en"                       302 "https://$APEX/en/"
for pg in request consult contact track; do
    expect_body    "/$pg/ يعرض صفحته"                                 "$APEX" "/$pg/"                     "HP-$pg-AR"
    expect_body    "/en/$pg/ يعرض النسخة الإنجليزية"                  "$APEX" "/en/$pg/"                  "HP-$pg-EN"
    expect_redirect "/$pg بلا شرطة مائلة يحوَّل إلى /$pg/"             "$APEX" "/$pg"                      302 "https://$APEX/$pg/"
    expect_redirect "/en/$pg بلا شرطة مائلة يحوَّل إلى /en/$pg/"       "$APEX" "/en/$pg"                   302 "https://$APEX/en/$pg/"
done
for pg in request consult track; do
    for pre in "" /en; do
        h="$(hdr "$APEX" "$pre/$pg/" x-robots-tag)"
        [ "$h" = "noindex" ] && ok "$pre/$pg/ بترويسة noindex" || bad "$pre/$pg/ بلا فهرسة" "noindex" "${h:-لا ترويسة}"
    done
done
for p in /contact/ /en/contact/ / /en/; do
    h="$(hdr "$APEX" "$p" x-robots-tag)"
    [ -z "$h" ] && ok "$p تُفهرس (بلا ترويسة)" || bad "$p تُفهرس" "لا ترويسة" "$h"
done
h="$(hdr "$APEX" "/staff-requests.html" x-robots-tag)"
[[ "$h" == noindex* ]] && ok "صفحة طلبات الفريق بلا فهرسة" || bad "صفحة طلبات الفريق بلا فهرسة" "noindex..." "${h:-لا ترويسة}"
h="$(hdr "$APEX" "/request/" content-security-policy)"
[[ "$h" == *"script-src 'self' 'unsafe-inline';"* && "$h" != *http* ]] && ok "سياسة CSP كما هي بلا مصادر خارجية" || bad "سياسة CSP" "script-src 'self' 'unsafe-inline' بلا http" "$h"
expect_body    "أصول صفحة الشركة /homepage/assets/ مفتوحة"            "$APEX" "/homepage/assets/home.css" "HP-CSS"
expect_body    "ملف /assets/ تطلبه الصفحات مفتوح"                    "$APEX" "/assets/logo-color.png"    "LOGO"
expect_body    "خط woff2 مفتوح"                                      "$APEX" "/fonts/thmanyahsans-Regular.woff2" "FONT"
expect_body    "/assets/ غير المسمّى مغلق (logo.webp)"               "$APEX" "/assets/logo.webp"         "SOON-PAGE" 503
expect_body    "صور /partners/ مغلقة (لا تطلبها الصفحات)"             "$APEX" "/partners/kscdr.png"       "SOON-PAGE" 503
expect_body    "og-cover.png مفتوح"                                  "$APEX" "/og-cover.png"             "OG"
expect_body    "api/company.php يردّ JSON"                           "$APEX" "/api/company.php?action=slots" '"slots"'
expect_body    "api/auth.php مفتوح (فحص النشر)"                       "$APEX" "/api/auth.php"             "AUTH-STUB"
expect_body    "/staff-requests.html مفتوح"                          "$APEX" "/staff-requests.html"      "STAFF-REQUESTS"
expect_redirect "/chat يحوّل إلى chat."                               "$APEX" "/chat"                     302 "https://$CHAT/"
expect_redirect "/chat/ بشرطة مائلة كذلك"                            "$APEX" "/chat/"                    302 "https://$CHAT/"
expect_body    "robots.txt مفتوح"                                    "$APEX" "/robots.txt"               "Sitemap: https://wesalinnovation.sa/sitemap.xml"
expect_body    "sitemap-home.xml مفتوح"                              "$APEX" "/sitemap-home.xml"         "<loc>https://wesalinnovation.sa/</loc>"
expect_body    "sitemap.xml يخدم خريطة النطاق الرئيسي"               "$APEX" "/sitemap.xml"              "<loc>https://wesalinnovation.sa/</loc>"
expect_redirect "رابط الدعوة القديم /?invite= يحوَّل إلى chat."       "$APEX" "/?invite=abc123"           302 "https://$CHAT/?invite=abc123"
expect_redirect "رابط إعادة التعيين القديم /?reset="                 "$APEX" "/?reset=tok9"              302 "https://$CHAT/?reset=tok9"
expect_redirect "رجوع الدعوة /?invited="                             "$APEX" "/?invited=1&t=ab"          302 "https://$CHAT/?invited=1&t=ab"
expect_redirect "/invite/{40} القديم يحوَّل إلى chat."                "$APEX" "/invite/$I40"              302 "https://$CHAT/invite/$I40"
expect_redirect "survey.html?s= القديم يحوَّل إلى chat."              "$APEX" "/survey.html?s=tok"        302 "https://$CHAT/survey.html?s=tok"
expect_redirect "index.html القديمة تحوَّل إلى chat."                 "$APEX" "/index.html"               302 "https://$CHAT/"
expect_redirect "/homepage/ يحوَّل إلى الجذر بلا حلقة"                "$APEX" "/homepage/"                302 "https://$APEX/"
expect_redirect "/homepage/index.html يحوَّل إلى الجذر"               "$APEX" "/homepage/index.html"      302 "https://$APEX/"
expect_redirect "/homepage/request/ يحوَّل إلى /request/"             "$APEX" "/homepage/request/"        302 "https://$APEX/request/"
expect_redirect "/homepage/en/consult/ يحوَّل إلى /en/consult/"       "$APEX" "/homepage/en/consult/"     302 "https://$APEX/en/consult/"
expect_redirect "/homepage/en/ يحوَّل إلى /en/"                       "$APEX" "/homepage/en/"             302 "https://$APEX/en/"
say "الإغلاق مع التبديل: ما بقي مغلقاً على المضيف الرئيسي"
for p in /login /ticket.html /api/tickets.php /api/invite-redeem.php /judges /judges.html /assets/judges-data.js /assets/judges-qa-ar.pdf /hello /hello/wall /hello-wall.html /partners/ /partners/index.html /corporate.html /mahfal/ /soon-not-real /request/x; do
    expect_body "$p مغلق" "$APEX" "$p" "SOON-PAGE" 503
done
for p in /.switch /.soon /.htaccess; do
    expect_code "$p لا يُقدَّم أبداً (ملفات النقطة محجوبة)" "$APEX" "$p" 403
done
say "الإغلاق مع التبديل: بقية المضيفات ما زالت «قريبًا»"
for h in "mahfal.$APEX" "judges.$APEX" "hello.$APEX" "partners.$APEX" "app.$APEX" "workspace.$APEX"; do
    for p in / /request/ /en/ /api/company.php?action=slots /assets/logo-color.png /homepage/assets/home.css /chat /staff-requests.html /sitemap.xml; do
        expect_body "$h$p مغلق" "$h" "$p" "SOON-PAGE" 503
    done
done
expect_body    "الدقيق: wesalinnovation.sa.evil.test لا يفتح"         "wesalinnovation.sa.evil.test" "/" "SOON-PAGE" 503
expect_body    "الدقيق: xwesalinnovation.sa لا يفتح"                  "xwesalinnovation.sa" "/"           "SOON-PAGE" 503
say "الإغلاق مع التبديل: chat. يعمل وصفحات الشركة ليست عليه"
expect_body    "الجذر على chat. هو المحادثة"                          "$CHAT" "/"                         "CHAT-APP"
expect_body    "الدخول على chat. يعمل"                               "$CHAT" "/login"                    "LOGIN-PAGE"
expect_body    "الدعوة على chat. تصل الواجهة"                        "$CHAT" "/invite/$I40"              "INVITE-STUB"
expect_body    "الاستبيان على chat. يعمل"                            "$CHAT" "/survey.html?s=tok"        "SURVEY"
expect_code    "/request/ ليس صفحة على chat."                        "$CHAT" "/request/"                 404
expect_body    "/homepage/ مغلق على chat."                          "$CHAT" "/homepage/"                "SOON-PAGE" 503
say "الإغلاق مع التبديل: الرجوع بحذف .switch يعيد «قريبًا» على المضيف الرئيسي"
rm -f "$DOCS/.switch"
for p in / /en/ /request/ /assets/logo-color.png /api/company.php?action=slots /staff-requests.html /chat /sitemap-home.xml; do
    expect_body "$p مغلق بلا .switch" "$APEX" "$p" "SOON-PAGE" 503
done
expect_body    "robots.txt وapi/auth.php يبقيان (مستثنيان دائماً)"    "$APEX" "/api/auth.php"             "AUTH-STUB"
expect_body    "chat. يبقى مفتوحاً"                                  "$CHAT" "/"                         "CHAT-APP"
rm -f "$DOCS/.soon"

# ------------------------------------------------------------- بعد التبديل
: > "$DOCS/.switch"
say "بعد التبديل (بوجود .switch)"
expect_body    "الجذر على النطاق الرئيسي صار صفحة الشركة"            "$APEX" "/"                         "HOMEPAGE"
expect_body    "الجذر على chat. ما زال المحادثة"                      "$CHAT" "/"                         "CHAT-APP"
expect_redirect "/chat يذهب إلى chat."                               "$APEX" "/chat"                     302 "https://$CHAT/"
expect_redirect "/chat على chat. لا يدور"                            "$CHAT" "/chat"                     302 "https://$CHAT/"
expect_body    "/login يعرض الشاشة نفسها بعد التبديل بلا تحويل"          "$APEX" "/login"                    "LOGIN-PAGE"
expect_body    "/hello بعد التبديل بلا تحويل"                          "$APEX" "/hello"                    "HELLO-PAGE"
expect_body    "و/hello/wall كذلك"                                    "$APEX" "/hello/wall"               "WALL-PAGE"
expect_redirect "رابط الدعوة القديم /?invite= يحفظ قيمته"            "$APEX" "/?invite=abc123"           302 "https://$CHAT/?invite=abc123"
expect_redirect "رابط إعادة التعيين القديم /?reset= يحفظ قيمته"       "$APEX" "/?reset=tok9"              302 "https://$CHAT/?reset=tok9"
expect_redirect "رجوع الدعوة /?invited=1&t= يحفظ الاستعلام"          "$APEX" "/?invited=1&trial_until=5&t=ab" 302 "https://$CHAT/?invited=1&trial_until=5&t=ab"
expect_redirect "index.html القديمة تذهب إلى chat."                   "$APEX" "/index.html"               302 "https://$CHAT/"
expect_redirect "survey.html?s= القديم يحفظ رمز الاستبيان"           "$APEX" "/survey.html?s=tok"        302 "https://$CHAT/survey.html?s=tok"
expect_redirect "/invite/{40} القديم يذهب إلى chat."                 "$APEX" "/invite/$I40"              302 "https://$CHAT/invite/$I40"
expect_body    "/invite/{40} على chat. يصل api/invite-redeem.php"     "$CHAT" "/invite/$I40"              "INVITE-STUB"
expect_body    "survey.html على chat. يعمل"                           "$CHAT" "/survey.html?s=tok"        "SURVEY"
expect_redirect "/homepage/ يعود إلى الجذر (وقتياً)"                 "$APEX" "/homepage/"                302 "https://$APEX/"
expect_redirect "/homepage بلا شرطة كذلك"                            "$APEX" "/homepage"                 302 "https://$APEX/"
expect_redirect "corporate.html يذهب إلى /homepage/ ثم الجذر"        "$APEX" "/corporate.html"           301 "/homepage/"
expect_body    "الجذر لا يدور رغم قاعدة /homepage/ (كتابة داخلية)"    "$APEX" "/"                         "HOMEPAGE"
expect_code    "api يعمل على النطاق الرئيسي (نموذج التذاكر)"           "$APEX" "/api/auth.php"             200
expect_code    "api يعمل على chat."                                  "$CHAT" "/api/auth.php"             200
expect_body    "sitemap.xml للنطاق الرئيسي: الجذر فقط"                "$APEX" "/sitemap.xml"              "<loc>https://wesalinnovation.sa/</loc>"
expect_body    "sitemap.xml لـ chat. يخصه"                            "$CHAT" "/sitemap.xml"              "<loc>https://chat.wesalinnovation.sa/</loc>"
expect_body    "robots.txt لـ chat. يشير إلى خريطته"                  "$CHAT" "/robots.txt"               "Sitemap: https://chat.wesalinnovation.sa/sitemap.xml"
expect_body    "robots.txt للنطاق الرئيسي كما هو"                     "$APEX" "/robots.txt"               "Sitemap: https://wesalinnovation.sa/sitemap.xml"
h="$(hdr "$CHAT" "/" x-robots-tag)"
[ -z "$h" ] && ok "chat. بعد التبديل قابلة للفهرسة (بلا noindex)" || bad "chat. بعد التبديل بلا noindex" "لا ترويسة" "$h"
expect_redirect "www يبقى يحوّل إلى النطاق الرئيسي بعد التبديل"      "www.$APEX" "/"                     301 "https://$APEX/"
expect_body    "مساحة العمل لا تتأثر بالتبديل"                         "$APEX" "/workspace/login"          "WS-FRONT"

# ------------------------------------------------------------- الرجوع
rm -f "$DOCS/.switch"
say "بعد حذف .switch: رجوع فوري بلا نشر"
expect_body    "الجذر عاد إلى المحادثة"                              "$APEX" "/"                         "CHAT-APP"
expect_code    "رابط الدعوة القديم عاد بلا تحويل"                     "$APEX" "/?invite=abc123"           200
expect_redirect "/chat عاد إلى الجذر"                                "$APEX" "/chat"                     302 "/"


# ------------------------------------------------------------- الملفات الحقيقية
# صفحات homepage/ وأصولها الفعلية (لا بدائل) تحت قواعد الإغلاق مع التبديل
say "الملفات الحقيقية: صفحات homepage/ وأصولها تُخدم 200، وما سواها من /assets/ مغلق"
if [ -f "$ROOT/homepage/index.html" ]; then
    cp -a "$ROOT/homepage/." "$DOCS/homepage/"
    mkdir -p "$DOCS/assets" "$DOCS/fonts"
    # كل مسار جذري تطلبه صفحات homepage/ وملفاتها (روابط وصور وخطوط وسكربتات)
    refs="$(grep -rhoE "/(assets|fonts)/[A-Za-z0-9_.-]+\.[a-z0-9]+" "$ROOT/homepage" --include=*.html --include=*.js --include=*.css | sort -u)"
    refs+=$'\n'"/og-cover.png"
    while IFS= read -r r; do
        [ -n "$r" ] && [ -f "$ROOT$r" ] && { mkdir -p "$DOCS$(dirname "$r")"; cp "$ROOT$r" "$DOCS$r"; }
    done <<<"$refs"
    for f in landing-editor.js landing-editor.css hello-puzzle.js logo-white.png logo-footer.webp judges-data.js; do
        [ -f "$ROOT/assets/$f" ] && cp "$ROOT/assets/$f" "$DOCS/assets/$f"
    done
    mkdir -p "$DOCS/assets/sources"; echo X > "$DOCS/assets/sources/moh.gov.sa.webp"
    chmod -R a+rX "$TMP"
    : > "$DOCS/.soon"; : > "$DOCS/.switch"; echo "SOON-PAGE" > "$DOCS/soon.html"

    # الصفحات: كل index.html تحت homepage/ خارج assets/ عبر رابطها العام (يقرأ الجسم canonical الصفحة نفسها)
    while IFS= read -r f; do
        rel="${f#"$ROOT/homepage/"}"; url="/${rel%index.html}"
        [ "$url" = "/" ] && canon="https://wesalinnovation.sa/" || canon="https://wesalinnovation.sa$url"
        expect_body "الصفحة الحقيقية $url تُخدم 200" "$APEX" "$url" "rel=\"canonical\" href=\"$canon\""
    done < <(find "$ROOT/homepage" -name index.html -not -path '*/assets/*' | sort)
    for f in request consult track; do
        for pre in "" /en; do
            h="$(hdr "$APEX" "$pre/$f/" x-robots-tag)"
            [ "$h" = "noindex" ] && ok "$pre/$f/ الحقيقية بترويسة noindex" || bad "$pre/$f/ الحقيقية بلا فهرسة" "noindex" "${h:-لا ترويسة}"
        done
    done
    h="$(hdr "$APEX" "/contact/" x-robots-tag)"; [ -z "$h" ] && ok "/contact/ الحقيقية تُفهرس" || bad "/contact/ الحقيقية" "لا ترويسة" "$h"
    for pre in "" /en; do
        h="$(hdr "$APEX" "$pre/track/" cache-control)"
        [ "$h" = "no-store" ] && ok "$pre/track/ بترويسة Cache-Control: no-store" || bad "$pre/track/ بلا تخزين" "no-store" "${h:-لا ترويسة}"
        h="$(hdr "$APEX" "$pre/track/" referrer-policy)"
        [ "$h" = "no-referrer" ] && ok "$pre/track/ بترويسة Referrer-Policy: no-referrer" || bad "$pre/track/ بلا Referer" "no-referrer" "${h:-لا ترويسة}"
        h="$(hdr "$APEX" "$pre/request/" referrer-policy)"
        [ "$h" = "strict-origin-when-cross-origin" ] && ok "$pre/request/ تبقى بسياسة Referer العامة" || bad "$pre/request/ سياسة Referer" "strict-origin-when-cross-origin" "${h:-لا ترويسة}"
        h="$(hdr "$APEX" "$pre/request/" cache-control)"
        [[ "$h" == "no-cache, must-revalidate" ]] && ok "$pre/request/ تبقى بتخزين html العام" || bad "$pre/request/ تخزين html" "no-cache, must-revalidate" "${h:-لا ترويسة}"
    done
    # أصول homepage/assets/ كلها (سكربتات النماذج وflags وqr وvendor وforms/) 200 وبإعادة تحقق في كل طلب
    n=0
    while IFS= read -r f; do
        rel="${f#"$ROOT/"}"
        out="$(hit "$APEX" "/$rel")"
        if [ "${out%%|*}" = "200" ]; then n=$((n + 1)); else bad "/$rel تُخدم 200" "200" "${out%%|*}"; fi
        h="$(hdr "$APEX" "/$rel" cache-control)"
        [ "$h" = "no-cache" ] || bad "/$rel إعادة تحقق في كل طلب" "no-cache" "${h:-لا ترويسة}"
    done < <(find "$ROOT/homepage/assets" -type f | sort)
    [ "$n" -gt 0 ] && ok "كل أصول homepage/assets/ ($n ملفاً) تُخدم 200 وبترويسة no-cache"
    # الأصول الجذرية التي تطلبها الصفحات
    while IFS= read -r r; do
        [ -n "$r" ] && [ -f "$ROOT$r" ] && expect_code "الأصل الجذري $r تطلبه الصفحات" "$APEX" "$r" 200
    done <<<"$refs"
    for f in logo-color.png mc-logo.svg short-address.png; do
        [ -f "$ROOT/assets/$f" ] || bad "assets/$f موجود في المستودع" "موجود" "غائب"
    done
    # ما سواها من /assets/ مغلق على الرئيسي أثناء .soon
    for r in /assets/landing-editor.js /assets/landing-editor.css /assets/hello-puzzle.js /assets/logo-white.png /assets/logo-footer.webp /assets/sources/moh.gov.sa.webp /assets/judges-data.js; do
        [ -f "$DOCS$r" ] && expect_body "$r مغلق على الرئيسي" "$APEX" "$r" "SOON-PAGE" 503
    done
    rm -f "$DOCS/.soon" "$DOCS/.switch"
else
    echo "  (homepage/index.html غير موجود: تخطّيت فحص الملفات الحقيقية)"
fi

echo
if [ "$fail" -eq 0 ]; then
    printf '\033[32mنجحت كل الفحوص (%d)\033[0m\n' "$pass"; exit 0
fi
printf '\033[31mفشل %d من %d\033[0m\n' "$fail" "$((pass + fail))"
[ -s "$TMP/error.log" ] && { echo "آخر أخطاء Apache:"; tail -5 "$TMP/error.log"; }
exit 1
