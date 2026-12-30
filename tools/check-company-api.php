<?php
/* ==========================================================================
 *  وصال: فحص واجهة صفحة الشركة (api/company.php وما يتبعها)
 *
 *  الاستخدام (على قاعدة بيانات تجريبية فقط، يرفض الفحص غير ذلك):
 *      COMPANY_TEST_DB_HOST=127.0.0.1 COMPANY_TEST_DB_PORT=3306 \
 *      COMPANY_TEST_DB_NAME=wesal_test COMPANY_TEST_DB_USER=... COMPANY_TEST_DB_PASS=... \
 *      php tools/check-company-api.php
 *
 *  يشغّل الخادم المدمج php -S على api/company.php الفعلية ويرسل إليها طلبات HTTP حقيقية:
 *  العقد كله، وحالات الخطأ، والرفع والتنزيل، والحجز المتزامن، وحد المعدّل، ودخول الفريق.
 *  لا يقرأ api/config.php الحقيقي ولا يلمسه: ينسخ ملفات api إلى مجلد مؤقت بإعداد قاعدة الفحص ويخدمه منه ثم يحذفه. لا كلمات سر في المستودع.
 * ========================================================================== */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("هذا السكربت يُشغَّل من الطرفية فقط.\n");
}

$ROOT = realpath(__DIR__ . '/..');
$env = fn(string $k, string $d = '') => getenv("COMPANY_TEST_$k") !== false ? (string)getenv("COMPANY_TEST_$k") : $d;
$dbName = $env('DB_NAME');
if ($dbName === '' || stripos($dbName, 'test') === false) {
    exit("اضبط COMPANY_TEST_DB_NAME على قاعدة اسمها يحوي test، فالفحص يكتب فيها ويفرّغ جداولها.\n");
}
$pdo = new PDO('mysql:host=' . $env('DB_HOST', '127.0.0.1') . ';port=' . $env('DB_PORT', '3306') . ';dbname=' . $dbName . ';charset=utf8mb4',
    $env('DB_USER'), $env('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

/* ---------- نسخة تشغيل معزولة وخادم ----------
 * لا يُقرأ api/config.php الحقيقي ولا يُلمس أبدًا (قد يشير إلى قاعدة حية أو محلية لغير هذا الفحص).
 * تُنسخ ملفات api/*.php (عدا config.php) إلى مجلد مؤقت بإعداد خاص يشير إلى قاعدة الفحص وحدها، ويُخدَم منه. */
$RUN = sys_get_temp_dir() . '/company-run-' . getmypid();
mkdir("$RUN/api", 0755, true);
foreach (glob("$ROOT/api/*.php") as $f) { if (basename($f) !== 'config.php') { copy($f, "$RUN/api/" . basename($f)); } }
$made = "<?php\ndefine('DB_HOST', " . var_export($env('DB_HOST', '127.0.0.1') . ';port=' . $env('DB_PORT', '3306'), true) . ");\n"
      . "define('DB_NAME', " . var_export($dbName, true) . ");\ndefine('DB_USER', " . var_export($env('DB_USER'), true) . ");\n"
      . "define('DB_PASS', " . var_export($env('DB_PASS'), true) . ");\ndefine('SITE_NAME', 'Wesal');\ndefine('SITE_URL', 'https://example.test');\n"
      . "define('MAIL_FROM', 'no-reply@example.test');\ndefine('MAIL_FROM_NAME', 'Wesal');\ndefine('CONTACT_TO', 'team@example.test');\n"
      . "define('COMPANY_UPLOAD_DIR', " . var_export(sys_get_temp_dir() . '/company-test-uploads-' . getmypid(), true) . ");\n"
      . "define('COMPANY_IDEM_PURGE_ODDS', 1);\n";
file_put_contents("$RUN/api/config.php", $made);
function rmTree(string $d): void { foreach (glob("$d/{,.}*", GLOB_BRACE) ?: [] as $f) { if (in_array(basename($f), ['.', '..'], true)) { continue; } is_dir($f) && !is_link($f) ? rmTree($f) : @unlink($f); } @rmdir($d); }
$sinkFile = sys_get_temp_dir() . '/company-mail-sink-' . getmypid() . '.txt';
$uploadDirTest = sys_get_temp_dir() . '/company-test-uploads-' . getmypid();
$sinkScript = sys_get_temp_dir() . '/company-sendmail-' . getmypid() . '.sh';
/* الكتابة في المصرف ذرّية: تُجمع الرسالة في ملف مؤقت ثم تُلحق كاملة مع فاصلها تحت قفل، فلا تتداخل رسالتان متزامنتان */
file_put_contents($sinkScript, "#!/bin/sh\ntmp=$(mktemp)\ncat > \"\$tmp\"\n(flock 9; cat \"\$tmp\" >> \"$sinkFile\"; printf '\\n=====MAIL=====\\n' >> \"$sinkFile\") 9>\"$sinkFile.lock\"\nrm -f \"\$tmp\"\n");
chmod($sinkScript, 0755);
file_put_contents($sinkFile, '');
$port = random_int(20000, 29999);
$base = "http://127.0.0.1:$port";
$server = proc_open(['php', '-d', 'upload_max_filesize=8M', '-d', 'post_max_size=40M', '-d', 'sendmail_path=' . $sinkScript, '-d', 'display_errors=0',
                     '-S', "127.0.0.1:$port", '-t', $RUN],
    [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $RUN, ['PHP_CLI_SERVER_WORKERS' => '8'] + $_ENV + ['PATH' => getenv('PATH')]);
$server2 = null;
register_shutdown_function(function () use ($server, &$server2, $RUN, $sinkFile, $sinkScript) {
    foreach ([$server, $server2] as $sv) { if (is_resource($sv)) { proc_terminate($sv); proc_close($sv); } }
    @unlink($sinkFile); @unlink($sinkFile . '.lock'); @unlink($sinkScript);
    rmTree($RUN); rmTree(sys_get_temp_dir() . '/company-test-uploads-' . getmypid());
});
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $port)) { break; } usleep(100000); }

/* ---------- أدوات ---------- */
$fails = 0; $total = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $fails, $total;
    $total++;
    if (!$ok) { $fails++; }
    echo ($ok ? '  ✓ ' : '  ✗ ') . $label . ($ok ? '' : ($detail !== '' ? "  [$detail]" : '')) . "\n";
}

/** طلب HTTP. $jar ملف الكوكي لعميل بعينه. يعيد [الحالة, الجسم المفكوك, الجسم الخام, الترويسات] */
function call(string $method, string $path, $body = null, array $headers = [], ?string $jar = null): array
{
    global $base;
    $ch = curl_init($base . $path);
    $send = $headers;
    if (is_array($body) && !array_filter($body, fn($v) => $v instanceof CURLFile || (is_array($v) && array_filter($v, fn($x) => $x instanceof CURLFile)))) {
        $isJson = true;
    } else { $isJson = false; }
    if (is_array($body) && !$isJson) {   // curl لا يقبل مصفوفات متداخلة: تُسطَّح إلى file[0] وfile[1]
        $flat = [];
        foreach ($body as $k => $v) {
            if (is_array($v)) { foreach (array_values($v) as $i => $x) { $flat["{$k}[$i]"] = $x; } } else { $flat[$k] = $v; }
        }
        $body = $flat;
    }
    if ($method === 'POST') {
        if ($isJson) { $send[] = 'Content-Type: application/json'; $body = json_encode($body, JSON_UNESCAPED_UNICODE); }
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $send, CURLOPT_TIMEOUT => 30, CURLOPT_CUSTOMREQUEST => $method]);
    if ($jar) { curl_setopt_array($ch, [CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]); }
    $raw = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $head = substr($raw, 0, $hs); $text = substr($raw, $hs);
    return [$status, json_decode($text, true), $text, $head];
}
/** الرد JSON سليم: يبدأ بقوس مباشرة بلا بايتات شاردة، ونوعه JSON */
function pureJson(array $r): bool { return str_starts_with($r[2], '{') && is_array($r[1]) && stripos($r[3], 'application/json') !== false; }
function api(string $action, string $method = 'GET', $body = null, array $q = [], array $h = [], ?string $jar = null): array
{
    return call($method, '/api/company.php?' . http_build_query(['action' => $action] + $q), $body, $h, $jar);
}
/** رسائل البريد التي وصلت إلى مصرف الفحص: [{to, subject, body}] */
function sinkMails(): array
{
    global $sinkFile;
    $out = [];
    $chunks = explode('=====MAIL=====', (string)file_get_contents($sinkFile));
    array_pop($chunks);   // ما بعد آخر فاصل رسالة قيد الكتابة (ناقصة): لا تُحتسب حتى تكتمل
    foreach ($chunks as $m) {
        if (trim($m) === '' || !preg_match('/^To: (.*)$/mi', $m, $to)) { continue; }
        $subject = '';
        if (preg_match('/^Subject: (.*)$/mi', $m, $sj)) { $subject = preg_match('/=\?UTF-8\?B\?(.*?)\?=/', $sj[1], $b) ? base64_decode($b[1]) : trim($sj[1]); }
        $parts = preg_split("/\r?\n\r?\n/", $m, 2);
        $body = $parts[1] ?? '';
        if (stripos($parts[0], 'Content-Transfer-Encoding: base64') !== false) { $body = (string)base64_decode($body); }
        $out[] = ['to' => trim($to[1]), 'subject' => $subject, 'body' => $body];
    }
    return $out;
}
/** رسائل لعنوان وموضوع يحتوي نصاً */
function mailsTo(string $to, string $needle = '', int $min = 0): array
{
    for ($i = 0; ; $i++) {   // البريد يُرسل بعد الرد على الزائر، فننتظر وصوله حتى 4 ثوانٍ
        $found = array_values(array_filter(sinkMails(), fn($m) => $m['to'] === $to && ($needle === '' || str_contains($m['subject'], $needle))));
        if (count($found) >= $min || $i >= 40) { return $found; }
        usleep(100000);
    }
}
function resetRate(): void { global $pdo; $pdo->exec('DELETE FROM rate_limits'); }
function mkTmp(string $name, string $content): string
{
    $p = sys_get_temp_dir() . '/cmpchk-' . getmypid() . '-' . $name;
    file_put_contents($p, $content); return $p;
}
function pdfBytes(int $pad = 0): string { return "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n" . str_repeat(' ', $pad); }
function pngBytes(): string { return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='); }

$riyadh = new DateTimeZone('Asia/Riyadh');
/** أول يوم بعد $after يوماً من اليوم يقع في الأيام المطلوبة (رقم date('w')) */
/** التاريخ المتوقع في البريد، مكتوب هنا مستقلًا عن شيفرة الواجهة: «الأحد 27 ديسمبر 2026» / "Sunday, 27 December 2026" */
function longDate(string $ymd, string $lang): string
{
    $ts = strtotime($ymd . ' 12:00 UTC'); $w = (int)gmdate('w', $ts); $mo = (int)gmdate('n', $ts) - 1;
    $ar = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
    $am = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
    if ($lang === 'en') { return gmdate('l, j F Y', $ts); }
    return $ar[$w] . ' ' . (int)gmdate('j', $ts) . ' ' . $am[$mo] . ' ' . gmdate('Y', $ts);
}
function dayOn(array $dows, int $after): string
{
    global $riyadh;
    $d = (new DateTimeImmutable('now', $riyadh))->modify("+$after days");
    while (!in_array((int)$d->format('w'), $dows, true)) { $d = $d->modify('+1 day'); }
    return $d->format('Y-m-d');
}
$valid = [
    'name' => 'سارة العتيبي', 'phone' => '+966501234567', 'email' => 'Sara@Example.com', 'capacity' => 'company', 'company_ar' => 'شركة المثال',
    'company_en' => 'Example Co', 'country' => 'sa', 'city' => 'Riyadh', 'service' => 'dev', 'details' => 'نحتاج نظامًا لإدارة الطلبات الداخلية.', 'lang' => 'ar',
];

/* تنظيف وتهيئة */
for ($i = 0; $i < 20; $i++) {   // ينشئ الجداول، ويعيد المحاولة إن لم يكن الخادم جاهزًا بعد
    $boot = call('GET', '/api/company.php?action=slots&dur=s&month=2026-12');
    if (($boot[1]['ok'] ?? false) === true) { break; }
    usleep(250000);
}
$sql0 = file_get_contents("$ROOT/schema.sql");
foreach (['users', 'audit_log'] as $t) {   // جدولا المنصة اللذان يلزمان دخول الفريق، من نسخة schema.sql
    if (preg_match('/CREATE TABLE IF NOT EXISTS ' . $t . ' \(.*?\) ENGINE[^;]*;/s', $sql0, $mm)) { $pdo->exec($mm[0]); }
}
foreach (['company_files', 'company_stages', 'company_submissions', 'company_seq', 'company_day_locks', 'company_digest', 'company_idem', 'rate_limits', 'users', 'audit_log'] as $t) { $pdo->exec("DELETE FROM $t"); }
try { $pdo->exec('DELETE FROM notifications'); } catch (Throwable $e) { /* يُنشأ عند أول إشعار */ }
$pw = bin2hex(random_bytes(8)) . 'Aa1';
$mk = $pdo->prepare("INSERT INTO users (name,email,phone,pass_hash,role,tokens_at,created_at) VALUES (?,?,?,?,?,NOW(),NOW())");
$mk->execute(['موظف تجريبي', 'staff-test@example.com', '0500000001', password_hash($pw, PASSWORD_DEFAULT), 'mod']);
$mk->execute(['مدير تجريبي', 'admin-test@example.com', '0500000004', password_hash($pw, PASSWORD_DEFAULT), 'admin']);
$mk->execute(['مراجع تجريبي', 'rev-test@example.com', '0500000003', password_hash($pw, PASSWORD_DEFAULT), 'reviewer']);
$mk->execute(['مستخدم عادي', 'user-test@example.com', '0500000002', password_hash($pw, PASSWORD_DEFAULT), 'user']);

echo "فحص واجهة صفحة الشركة\n\n";

/* ---------- المخطط ---------- */
echo "المخطط\n";
$sql = file_get_contents("$ROOT/schema.sql");
$norm = fn(string $s) => preg_replace('/\s+/', ' ', trim($s));
define('COMPANY_API', 1);
$libSrc = file_get_contents("$ROOT/api/company-lib.php");
preg_match('/const COMPANY_SCHEMA = \[(.*?)\n\];/s', $libSrc, $m);
eval('$schema = [' . $m[1] . "\n];");
$allIn = true;
foreach ($schema as $q) { if (!str_contains($norm($sql), $norm($q) . ';')) { $allIn = false; } }
check('schema.sql يحوي كل جداول COMPANY_SCHEMA حرفياً', $allIn && count($schema) === 7);

/* ---------- المواعيد ---------- */
echo "\nالمواعيد\n";
$month = (new DateTimeImmutable('now', $riyadh))->modify('+1 month')->format('Y-m');
$r = api('slots', 'GET', null, ['dur' => 'm', 'month' => $month]);
check('slots: JSON سليم وtz والأيام', $r[0] === 200 && pureJson($r) && $r[1]['ok'] === true && $r[1]['tz'] === 'Asia/Riyadh' && is_array($r[1]['days']) && $r[1]['days'], $r[2]);
$days = $r[1]['days'] ?? [];
$onlyWork = true; $inHours = true; $noBreak = true; $step = true;
foreach ($days as $d => $starts) {
    $w = (int)(new DateTimeImmutable($d, $riyadh))->format('w');
    if ($w > 4) { $onlyWork = false; }
    foreach ($starts as $s) {
        if ($s < 540 || $s + 45 > 1020) { $inHours = false; }
        if ($s < 780 && $s + 45 > 720) { $noBreak = false; }
        if (($s - 540) % 30 !== 0) { $step = false; }
    }
}
check('الأحد إلى الخميس فقط', $onlyWork);
check('كل موعد بين 9:00 و17:00 وينتهي قبل 17:00', $inHours);
check('لا موعد يتقاطع مع الاستراحة 12:00 إلى 13:00', $noBreak);
check('البدايات كل 30 دقيقة', $step);
$r = api('slots', 'GET', null, ['dur' => 'l', 'month' => $month]);
$maxL = max(array_map('max', $r[1]['days'] ?: [[0]]));
check('مدة 120 دقيقة: آخر بداية 15:00 (900)', $maxL === 900, (string)$maxL);
$r = api('slots', 'GET', null, ['dur' => 's', 'month' => '2020-01']);
check('شهر ماضٍ: days كائن فارغ {}', $r[0] === 200 && str_contains($r[2], '"days":{}'), $r[2]);
$far = (new DateTimeImmutable('now', $riyadh))->modify('+4 months')->format('Y-m');
$r = api('slots', 'GET', null, ['dur' => 's', 'month' => $far]);
check('أبعد من 60 يومًا: لا مواعيد', $r[0] === 200 && str_contains($r[2], '"days":{}'));
$r = api('slots', 'GET', null, ['dur' => 'x', 'month' => $month]);
check('مدة خاطئة: 400 bad_dur', $r[0] === 400 && $r[1]['code'] === 'bad_dur' && pureJson($r));
$r = api('slots', 'GET', null, ['dur' => 's', 'month' => '2026-13']);
check('شهر خاطئ: 400 bad_month', $r[0] === 400 && $r[1]['code'] === 'bad_month');
$r = api('slots', 'POST', []);
check('slots بـ POST: 405 method', $r[0] === 405 && $r[1]['code'] === 'method');
$r = api('nothing');
check('إجراء مجهول: 400 bad_action', $r[0] === 400 && $r[1]['code'] === 'bad_action');

/* منطق نقي: المهلة والمدى وتعدد المستشارين */
foreach (['lib', 'slots', 'files', 'mail', 'actions', 'digest'] as $l) { require_once "$ROOT/api/company-$l.php"; }
$mon = dayOn([1], 10);
$noon = (new DateTimeImmutable($mon . ' 00:00', $riyadh))->getTimestamp();
check('نقي: يوم عمل بلا حجوزات يعطي البدايات كلها', companyOpenStarts($mon, 45, [], $noon - 86400 * 5) === companyDayStarts(45));
check('نقي: حجز قائم يستبعد ما يقاطعه (مستشار واحد)', !in_array(600, companyOpenStarts($mon, 45, [[570, 45]], $noon - 86400 * 5), true));
check('نقي: مستشاران يسمحان بحجز متزامن واحد', in_array(600, companyOpenStarts($mon, 45, [[570, 45]], $noon - 86400 * 5, 2), true)
    && !in_array(600, companyOpenStarts($mon, 45, [[570, 45], [600, 20]], $noon - 86400 * 5, 2), true));
check('نقي: المهلة 24 ساعة (قبلها بـ23 ساعة يُستبعد 9:00)', !in_array(540, companyOpenStarts($mon, 20, [], $noon + 9 * 3600 - 23 * 3600), true)
    && in_array(540, companyOpenStarts($mon, 20, [], $noon + 9 * 3600 - 24 * 3600), true));
check('نقي: يوم الجمعة والسبت بلا مواعيد', companyOpenStarts(dayOn([5], 10), 20, [], time()) === [] && companyOpenStarts(dayOn([6], 10), 20, [], time()) === []);
check('نقي: بعد 60 يومًا بلا مواعيد', companyOpenStarts((new DateTimeImmutable('now', $riyadh))->modify('+61 days')->format('Y-m-d'), 20, [], time()) === []);

/* ---------- طلب الخدمة ---------- */
echo "\nطلب الخدمة\n";
resetRate();
$r = api('request', 'POST', $valid);
check('request: ok وref وtoken', $r[0] === 200 && pureJson($r) && $r[1]['ok'] === true && preg_match('/^WSL-R-\d{4}-0001$/', $r[1]['ref']) && preg_match('/^[a-f0-9]{32}$/', $r[1]['token']), $r[2]);
$reqRef = $r[1]['ref']; $reqTok = $r[1]['token'];
$r2 = api('request', 'POST', ['lang' => 'en', 'capacity' => 'self', 'country' => 'AE', 'city' => 'Dubai'] + $valid);
check('request ثانٍ بالإنجليزي: التسلسل 0002 والرمز مختلف', $r2[1]['ok'] === true && str_ends_with($r2[1]['ref'], '-0002') && $r2[1]['token'] !== $reqTok, $r2[2]);
$row = $pdo->query("SELECT * FROM company_submissions WHERE ref='$reqRef'")->fetch();
check('الحفظ: البريد صغير والجوال كما هو والحالة الأولى received', $row['email'] === 'sara@example.com' && $row['phone'] === '+966501234567' && $row['status'] === 'received' && $row['kind'] === 'request');

$bad = [
    'اسم ناقص' => [['name' => ''], 'bad_name', 'name'],
    'جوال بلا +' => [['phone' => '966501234567'], 'bad_phone', 'phone'],
    'جوال محلي 05' => [['phone' => '0501234567'], 'bad_phone', 'phone'],
    'جوال قصير (7 أرقام)' => [['phone' => '+9665012'], 'bad_phone', 'phone'],
    'جوال طويل (16 رقمًا)' => [['phone' => '+9665012345678901'], 'bad_phone', 'phone'],
    'جوال بمسافات' => [['phone' => '+966 50 123 4567'], 'bad_phone', 'phone'],
    'جوال بأرقام هندية' => [['phone' => '+٩٦٦٥٠١٢٣٤٥٦٧'], 'bad_phone', 'phone'],
    'بريد خاطئ' => [['email' => 'not-an-email'], 'bad_email', 'email'],
    'بريد بسطر جديد' => [['email' => "a@b.com\nBcc: x@y.com"], 'bad_email', 'email'],
    'صفة خاطئة' => [['capacity' => 'gov'], 'bad_capacity', 'capacity'],
    'شركة بلا اسم إنجليزي' => [['company_en' => ''], 'bad_company', 'company_en'],
    'دولة خاطئة' => [['country' => 'saudi'], 'bad_country', 'country'],
    'مدينة ناقصة' => [['city' => ''], 'bad_city', 'city'],
    'خدمة خاطئة' => [['service' => 'xx'], 'bad_service', 'service'],
    'تفاصيل قصيرة' => [['details' => 'قصير'], 'bad_details', 'details'],
    'تفاصيل 1001 حرف' => [['details' => str_repeat('ا', 1001)], 'bad_details', 'details'],
];
foreach ($bad as $label => [$over, $code, $field]) {
    resetRate();
    $r = api('request', 'POST', $over + $valid);
    check("request خطأ: $label", $r[0] === 400 && pureJson($r) && $r[1]['ok'] === false && $r[1]['code'] === $code && ($r[1]['field'] ?? '') === $field && $r[1]['error'] !== '', $r[2]);
}
resetRate();
$r = api('request', 'POST', ['lang' => 'en', 'phone' => 'x'] + $valid);
check('خطأ بالإنجليزي: النص بلا حرف عربي', $r[1]['code'] === 'bad_phone' && !preg_match('/\p{Arabic}/u', $r[1]['error']), $r[2]);
$r = api('request', 'POST', ['phone' => 'x'] + $valid);
check('خطأ بالعربي: النص عربي', (bool)preg_match('/\p{Arabic}/u', $r[1]['error']));
check('رد الخطأ بلا شرطات طويلة أو قصيرة', !preg_match('/[\x{2013}\x{2014}]/u', $r[2]));
$r = api('request', 'POST', ['capacity' => 'self', 'company_en' => ''] + $valid);
check('فرد: اسم الشركة غير مطلوب', $r[1]['ok'] === true, $r[2]);
$r = call('POST', '/api/company.php?action=request', 'not json {', ['Content-Type: application/json']);
check('جسم JSON تالف: 400 JSON سليم', $r[0] === 400 && pureJson($r));

/* الملفات */
resetRate();
function multipart(array $fields, string $name, array $files): array { return $fields + [$name => $files]; }
$pdf = mkTmp('a.pdf', pdfBytes()); $png = mkTmp('a.png', pngBytes());
$fields = $valid + [];
$r = api('request', 'POST', $fields + ['file' => new CURLFile($pdf, 'application/pdf', 'عقد.pdf')]);
check('request مع pdf: ok', $r[1]['ok'] === true, $r[2]);
$withFile = $r[1];
$exe = mkTmp('evil.pdf', "MZ\x90\x00\x03 not a pdf at all, windows executable");
$r = api('request', 'POST', $fields + ['file' => new CURLFile($exe, 'application/pdf', 'evil.pdf')]);
check('ملف pdf مزيّف المحتوى: 415 file_type', $r[0] === 415 && $r[1]['code'] === 'file_type', $r[2]);
$txt = mkTmp('a.exe', pdfBytes());
$r = api('request', 'POST', $fields + ['file' => new CURLFile($txt, 'application/pdf', 'a.exe')]);
check('امتداد exe: 415 file_type', $r[0] === 415 && $r[1]['code'] === 'file_type');
$php = mkTmp('s.php', '<?php echo 1;');
$r = api('request', 'POST', $fields + ['file' => new CURLFile($php, 'image/png', 'x.png')]);
check('كود php باسم png: 415 file_type', $r[0] === 415 && $r[1]['code'] === 'file_type');
$zipDoc = mkTmp('z.docx', "PK\x03\x04" . str_repeat("\0", 40));
$r = api('request', 'POST', $fields + ['file' => new CURLFile($zipDoc, 'application/zip', 'z.docx')]);
check('docx ليس وثيقة Word: 415 file_type', $r[0] === 415 && $r[1]['code'] === 'file_type');
$big = mkTmp('big.pdf', pdfBytes(5242880 + 10));
$r = api('request', 'POST', $fields + ['file' => new CURLFile($big, 'application/pdf', 'big.pdf')]);
check('ملف أكبر من 5MB: 413 file_size', $r[0] === 413 && $r[1]['code'] === 'file_size' && pureJson($r), $r[2]);
$edge = mkTmp('edge.pdf', pdfBytes(5242880 - strlen(pdfBytes())));
$r = api('request', 'POST', $fields + ['file' => new CURLFile($edge, 'application/pdf', 'edge.pdf')]);
check('ملف 5MB بالضبط مقبول', $r[1]['ok'] === true, $r[2]);
$r = api('request', 'POST', $fields + ['file' => [new CURLFile($pdf, 'application/pdf', 'a.pdf'), new CURLFile($png, 'image/png', 'b.png')]]);
check('request بملفين: 400 files_count', $r[0] === 400 && $r[1]['code'] === 'files_count', $r[2]);
check('الملفات المرفوضة لم تُحفظ في القاعدة', (int)$pdo->query('SELECT COUNT(*) FROM company_files')->fetchColumn() === 2);
check('الملفات المخزنة بأسماء عشوائية .bin خارج الجذر العام',
    (function () use ($pdo, $ROOT) {
        $names = $pdo->query('SELECT stored_name FROM company_files')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($names as $n) { if (!preg_match('/^[a-f0-9]{32}\.bin$/', $n)) { return false; } }
        $root = defined('COMPANY_UPLOAD_DIR') ? COMPANY_UPLOAD_DIR : '';
        return $names && !str_starts_with($root ?: '/tmp', $ROOT);
    })());

/* ---------- الاستشارة ---------- */
echo "\nحجز الاستشارة\n";
resetRate();
$day = dayOn([0, 1, 2, 3, 4], 3);
$consult = ['name' => 'خالد الحربي', 'gender' => 'm', 'phone' => '+966555000111', 'email' => 'k@example.com', 'topic' => 'dx',
            'note' => 'نريد تقييم جاهزية التحول الرقمي.', 'dur' => 'm', 'date' => $day, 'time' => 600, 'consent' => true, 'lang' => 'ar'];
$r = api('consult', 'POST', $consult);
check('consult: ok وref يبدأ بـ K', $r[0] === 200 && pureJson($r) && $r[1]['ok'] && preg_match('/^WSL-K-\d{4}-0001$/', $r[1]['ref']), $r[2]);
$kRef = $r[1]['ref']; $kTok = $r[1]['token'];
$r = api('consult', 'POST', $consult);
check('الموعد نفسه مرة ثانية: 409 slot_taken', $r[0] === 409 && $r[1]['code'] === 'slot_taken' && pureJson($r), $r[2]);
$r = api('consult', 'POST', ['time' => 630, 'dur' => 'l'] + $consult);
check('موعد يتقاطع جزئيًا بمدة أخرى: 409', $r[0] === 409 && $r[1]['code'] === 'slot_taken');
$r = api('consult', 'POST', ['time' => 645, 'dur' => 's'] + $consult);
check('بداية ليست من مضاعفات 30 دقيقة: 409', $r[0] === 409);
$r = api('consult', 'POST', ['time' => 645 + 0] + $consult);
$r = api('consult', 'POST', ['time' => 500] + $consult);
check('قبل الدوام (8:20): 409', $r[0] === 409 && $r[1]['code'] === 'slot_taken');
$r = api('consult', 'POST', ['time' => 1000, 'dur' => 'm'] + $consult);
check('ينتهي بعد 17:00: 409', $r[0] === 409);
$r = api('consult', 'POST', ['time' => 720] + $consult);
check('داخل الاستراحة: 409', $r[0] === 409);
$r = api('consult', 'POST', ['date' => dayOn([5], 5)] + $consult);
check('يوم الجمعة: 409', $r[0] === 409);
$today = (new DateTimeImmutable('now', $riyadh))->format('Y-m-d');
$r = api('consult', 'POST', ['date' => $today] + $consult);
check('اليوم نفسه (أقل من 24 ساعة): 409', $r[0] === 409);
$r = api('consult', 'POST', ['date' => (new DateTimeImmutable('now', $riyadh))->modify('+70 days')->format('Y-m-d')] + $consult);
check('بعد 60 يومًا: 409', $r[0] === 409);
foreach ([['consent', false, 'consent_required'], ['gender', 'x', 'bad_gender'], ['topic', 'zz', 'bad_topic'], ['note', 'قصير', 'bad_note'], ['dur', 'q', 'bad_dur'],
          ['date', '2026-02-30', 'bad_date'], ['time', 'abc', 'bad_time'], ['phone', '123', 'bad_phone']] as [$k, $v, $code]) {
    $r = api('consult', 'POST', [$k => $v] + $consult);
    check("consult خطأ: $k", $r[0] === 400 && $r[1]['code'] === $code, $r[2]);
}
$r = api('consult', 'POST', ['consent' => 'true', 'time' => 660, 'dur' => 20] + $consult);
check('consent نصية "true" ومدة بالدقائق 20 مقبولتان', $r[1]['ok'] === true, $r[2]);

/* الحجز المتزامن */
echo "\nالتزامن\n";
$race = dayOn([0, 1, 2, 3, 4], 6);
$okCount = 0; $takenCount = 0; $other = [];
for ($round = 0; $round < 3; $round++) {
    resetRate();
    $time = [540, 660, 810][$round];
    $mh = curl_multi_init(); $hs = [];
    for ($i = 0; $i < 5; $i++) {
        $ch = curl_init($base . '/api/company.php?action=consult');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['email' => "r$round$i@example.com", 'date' => $race, 'time' => $time, 'dur' => 'm'] + $consult)]);
        curl_multi_add_handle($mh, $ch); $hs[] = $ch;
    }
    do { curl_multi_exec($mh, $active); curl_multi_select($mh, 0.2); } while ($active);
    $ok = 0; $taken = 0;
    foreach ($hs as $ch) {
        $j = json_decode((string)curl_multi_getcontent($ch), true);
        if (($j['ok'] ?? false) === true) { $ok++; } elseif (($j['code'] ?? '') === 'slot_taken') { $taken++; } else { $other[] = $j; }
        curl_multi_remove_handle($mh, $ch);
    }
    $okCount += $ok; $takenCount += $taken;
    check("جولة تزامن " . ($round + 1) . ": حجز واحد فقط و4 رفضها slot_taken", $ok === 1 && $taken === 4, "ok=$ok taken=$taken " . json_encode($other, JSON_UNESCAPED_UNICODE));
}
$dups = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT slot_date, slot_start FROM company_submissions WHERE kind='consult' GROUP BY slot_date, slot_start HAVING COUNT(*) > 1) t")->fetchColumn();
check('لا موعد محجوز مرتين في القاعدة', $dups === 0);
$refs = $pdo->query('SELECT ref FROM company_submissions')->fetchAll(PDO::FETCH_COLUMN);
check('كل المراجع فريدة', count($refs) === count(array_unique($refs)));
$seqOk = true;
foreach (['K', 'R'] as $p) {
    $ns = array_map(fn($x) => (int)substr($x, -4), array_filter($refs, fn($x) => str_contains($x, "-$p-")));
    sort($ns);
    if ($ns !== range(1, count($ns))) { $seqOk = false; }
}
check('التسلسل متصل بلا فجوات ولا تكرار', $seqOk);
$r = api('slots', 'GET', null, ['dur' => 'm', 'month' => substr($race, 0, 7)]);
check('الموعد المحجوز يختفي من slots', !in_array(540, $r[1]['days'][$race] ?? [], true));

/* ---------- التواصل ---------- */
echo "\nرسالة التواصل\n";
resetRate();
$contact = ['type' => 'ptn', 'name' => 'Omar Said', 'gender' => 'm', 'phone' => '+971501234567', 'email' => 'omar@example.com',
            'desc' => 'We would like to discuss a partnership.', 'consent' => 'true', 'lang' => 'en'];
$five = []; for ($i = 1; $i <= 5; $i++) { $five["files[" . ($i - 1) . "]"] = new CURLFile($i % 2 ? $pdf : $png, $i % 2 ? 'application/pdf' : 'image/png', "f$i." . ($i % 2 ? 'pdf' : 'png')); }
$r = api('contact', 'POST', $contact + $five);
check('contact بخمسة ملفات: ok وref يبدأ بـ C', $r[0] === 200 && $r[1]['ok'] && preg_match('/^WSL-C-\d{4}-0001$/', $r[1]['ref']), $r[2]);
$cRef = $r[1]['ref']; $cTok = $r[1]['token'];
$six = $five + ['files[5]' => new CURLFile($pdf, 'application/pdf', 'f6.pdf')];
$r = api('contact', 'POST', $contact + $six);
check('contact بستة ملفات: 400 files_count', $r[0] === 400 && $r[1]['code'] === 'files_count', $r[2]);
$r = api('contact', 'POST', ['type' => 'zzz'] + $contact);
check('contact نوع خاطئ: bad_type', $r[1]['code'] === 'bad_type');
$r = api('contact', 'POST', ['desc' => 'short'] + $contact);
check('contact وصف قصير: bad_desc', $r[1]['code'] === 'bad_desc');
$r = api('contact', 'POST', $contact);
check('contact بلا ملفات مقبول', $r[1]['ok'] === true);

/* ---------- البريد الفعلي عند الإرسال ---------- */
echo "\nبريد المعاملات عند الإرسال\n";
$mUser = mailsTo('sara@example.com', $reqRef, 1);
$mTeam = mailsTo('team@example.test', $reqRef, 1);
check('تأكيد لمقدم الطلب (بلغته العربية) فيه المرجع ورابط التتبع بالرمز', count($mUser) === 1 && str_contains($mUser[0]['body'], '/track/?ref=' . $reqRef . '&amp;t=' . $reqTok) && preg_match('/\p{Arabic}/u', $mUser[0]['subject']), json_encode($mUser, JSON_UNESCAPED_UNICODE));
check('بريد الفريق الفوري بكل التفاصيل ورابط الشاشة وبلا الرمز', count($mTeam) === 1 && str_contains($mTeam[0]['body'], 'staff-requests.html?ref=' . $reqRef) && str_contains($mTeam[0]['body'], '+966501234567') && !str_contains($mTeam[0]['body'], $reqTok));
$enRef = $r2[1]['ref'];
$mEn = mailsTo('sara@example.com', $enRef, 1);
check('طلب بالإنجليزية: التأكيد بالإنجليزية ورابط /en/track/', count($mEn) === 1 && str_contains($mEn[0]['body'], '/en/track/?ref=' . $enRef) && !preg_match('/\p{Arabic}/u', str_replace('سارة العتيبي', '', $mEn[0]['subject'] . $mEn[0]['body'])), $mEn[0]['subject'] ?? '');
check('تأكيد الاستشارة يذكر الموعد بتوقيت الرياض', (function () use ($kRef, $day) { $m = mailsTo('k@example.com', $kRef, 1); return count($m) === 1 && str_contains($m[0]['body'], longDate($day, 'ar')) && str_contains($m[0]['body'], '10:00'); })());

/* ---------- التتبع ---------- */
echo "\nالتتبع والتنزيل\n";
resetRate();
$t = api('track', 'GET', null, ['ref' => $reqRef, 't' => $reqTok]);
check('track طلب: العقد كاملاً', $t[0] === 200 && pureJson($t) && $t[1]['kind'] === 'request' && $t[1]['ref'] === $reqRef && $t[1]['status'] === 'received'
    && array_column($t[1]['stages'], 'key') === ['received', 'review', 'contacted', 'progress', 'done']
    && $t[1]['stages'][0]['state'] === 'current' && preg_match('/^\d{4}-\d\d-\d\dT[\d:]+Z$/', $t[1]['stages'][0]['at']) && $t[1]['stages'][1]['at'] === null
    && isset($t[1]['summary']['service'], $t[1]['text'], $t[1]['files'], $t[1]['created_at']), $t[2]);
check('track لا يكشف الجوال ولا البريد كاملين (يعيدهما مقنَّعين فقط)', !str_contains($t[2], '966501234567') && !str_contains(strtolower($t[2]), 'sara@example.com') && ($t[1]['summary']['phone'] ?? '') === '+966 5• ••• ••67' && ($t[1]['summary']['email'] ?? '') === 's•••@example.com');
$t = api('track', 'GET', null, ['ref' => $kRef, 'token' => $kTok]);
check('track استشارة: مراحلها وsummary (التاريخ والوقت)', $t[1]['kind'] === 'consult' && array_column($t[1]['stages'], 'key') === ['booked', 'confirmed', 'held', 'summary']
    && $t[1]['status'] === 'booked' && $t[1]['summary']['date'] === $day && $t[1]['summary']['time'] === 600, $t[2]);
$t = api('track', 'GET', null, ['ref' => $cRef, 't' => $cTok]);
check('track رسالة: مراحلها وخمسة ملفات', $t[1]['kind'] === 'contact' && array_column($t[1]['stages'], 'key') === ['received', 'review', 'routed', 'replied', 'closed'] && count($t[1]['files']) === 5
    && $t[1]['files'][0]['name'] === 'f1.pdf' && $t[1]['files'][0]['size'] > 0, $t[2]);
$wrongTok = api('track', 'GET', null, ['ref' => $reqRef, 't' => str_repeat('a', 32)]);
$wrongRef = api('track', 'GET', null, ['ref' => 'WSL-R-2026-9999', 't' => $reqTok]);
$garbage = api('track', 'GET', null, ['ref' => '<x>', 't' => 'zz']);
check('رمز خاطئ ومرجع خاطئ ومدخل تالف: الرد نفسه 404', $wrongTok[0] === 404 && $wrongTok[2] === $wrongRef[2] && $wrongRef[2] === $garbage[2] && $wrongTok[1]['code'] === 'not_found', $wrongTok[2]);
$t = api('track', 'GET', null, ['ref' => $reqRef, 't' => $reqTok, 'lang' => 'en']);
$wrongEn = api('track', 'GET', null, ['ref' => $reqRef, 't' => str_repeat('b', 32), 'lang' => 'en']);
check('404 بالإنجليزي بلا حرف عربي', !preg_match('/\p{Arabic}/u', $wrongEn[1]['error']));

$id = (int)$pdo->query("SELECT id FROM company_submissions WHERE ref='{$cRef}'")->fetchColumn();
$d = api('download', 'GET', null, ['ref' => $cRef, 't' => $cTok, 'n' => 1]);
check('download بالرمز الصحيح: مرفق attachment بنوع pdf وnosniff', $d[0] === 200 && stripos($d[3], 'Content-Disposition: attachment') !== false && stripos($d[3], 'application/pdf') !== false
    && stripos($d[3], 'nosniff') !== false && str_starts_with($d[2], '%PDF'));
$d = api('download', 'GET', null, ['ref' => $cRef, 't' => str_repeat('c', 32), 'n' => 1]);
check('download برمز خاطئ: 404 JSON ولا يُنزَّل شيء', $d[0] === 404 && pureJson($d) && stripos($d[3], 'attachment') === false);
$d = api('download', 'GET', null, ['ref' => $cRef, 't' => $cTok, 'n' => 9]);
check('download رقم ملف غير موجود: 404', $d[0] === 404 && pureJson($d));
$d = api('download', 'GET', null, ['ref' => $cRef, 't' => $cTok, 'n' => '../1']);
check('download رقم ملف مشبوه: 404', $d[0] === 404);

/* ---------- الفريق ---------- */
echo "\nأوامر الفريق\n";
$jar = tempnam(sys_get_temp_dir(), 'cj'); $jar2 = tempnam(sys_get_temp_dir(), 'cj');
$st = api('staff_list', 'GET', null, [], [], $jar);
check('staff_list بلا دخول: 401 JSON', $st[0] === 401 && $st[1]['code'] === 'unauthorized' && pureJson($st));
$lg = call('POST', '/api/auth.php', ['action' => 'login', 'email' => 'user-test@example.com', 'password' => $pw], [], $jar2);
$st = api('staff_list', 'GET', null, [], [], $jar2);
check('حساب مستخدم عادي: 403 forbidden', $lg[1]['ok'] === true && $st[0] === 403 && $st[1]['code'] === 'forbidden', $st[2]);
$lg = call('POST', '/api/auth.php', ['action' => 'login', 'email' => 'staff-test@example.com', 'password' => $pw], [], $jar);
$st = api('staff_list', 'GET', null, [], [], $jar);
check('موظف: staff_list يعيد العناصر والعدّادات وcsrf', $lg[1]['ok'] === true && $st[0] === 200 && pureJson($st) && count($st[1]['items']) >= 8 && $st[1]['counts']['consult'] >= 3 && strlen($st[1]['csrf']) === 32
    && !str_contains($st[2], $reqTok), $st[2]);
$csrf = $st[1]['csrf'];
/* دور مراجع المحتوى خارج صلاحية الشركة؛ المدير والمشرف داخلها */
$jarRev = tempnam(sys_get_temp_dir(), 'cj'); $jarAdm = tempnam(sys_get_temp_dir(), 'cj');
call('POST', '/api/auth.php', ['action' => 'login', 'email' => 'rev-test@example.com', 'password' => $pw], [], $jarRev);
call('POST', '/api/auth.php', ['action' => 'login', 'email' => 'admin-test@example.com', 'password' => $pw], [], $jarAdm);
$rl = api('staff_list', 'GET', null, [], [], $jarRev);
$ru = api('staff_update', 'POST', ['ref' => 'WSL-R-2026-0001', 'status' => 'review'], [], [], $jarRev);
$rd = api('staff_download', 'GET', null, ['ref' => 'WSL-R-2026-0001', 'n' => 1], [], $jarRev);
$al = api('staff_list', 'GET', null, [], [], $jarAdm);
check('مراجع المحتوى: staff_list وstaff_update وstaff_download كلها 403 forbidden', $rl[0] === 403 && $ru[0] === 403 && $rd[0] === 403 && $rl[1]['code'] === 'forbidden' && !str_contains($rl[2], 'items'), $rl[2]);
check('مدير النظام: staff_list يعمل', $al[0] === 200 && $al[1]['ok'] === true && count($al[1]['items']) >= 8, $al[2]);
$f = api('staff_list', 'GET', null, ['kind' => 'consult', 'status' => 'booked'], [], $jar);
check('مرشح kind وstatus', $f[1]['total'] >= 3 && count(array_unique(array_column($f[1]['items'], 'kind'))) === 1);
$f = api('staff_list', 'GET', null, ['q' => $cRef], [], $jar);
check('بحث بالرقم المرجعي', $f[1]['total'] === 1 && $f[1]['items'][0]['ref'] === $cRef && count($f[1]['items'][0]['files']) === 5);
$u = api('staff_update', 'POST', ['ref' => $reqRef, 'status' => 'review'], [], [], $jar);
check('staff_update بلا CSRF: 403', $u[0] === 403 && $u[1]['code'] === 'bad_csrf', $u[2]);
$u = api('staff_update', 'POST', ['ref' => $reqRef, 'status' => 'review'], [], ['X-CSRF-Token: ' . $csrf], $jar2);
check('staff_update بحساب غير موظف: 403', $u[0] === 403);
$u = api('staff_update', 'POST', ['ref' => $reqRef, 'status' => 'closed'], [], ['X-CSRF-Token: ' . $csrf], $jar);
check('حالة من نوع آخر: 400 bad_status', $u[0] === 400 && $u[1]['code'] === 'bad_status');
$u = api('staff_update', 'POST', ['ref' => $reqRef, 'status' => 'progress'], [], ['X-CSRF-Token: ' . $csrf], $jar);
check('staff_update بـ CSRF: ok', $u[0] === 200 && $u[1]['ok'] && $u[1]['item']['status'] === 'progress', $u[2]);
$t = api('track', 'GET', null, ['ref' => $reqRef, 't' => $reqTok]);
$states = array_column($t[1]['stages'], 'state');
check('التتبع يعكس الحالة: done done done current todo', $t[1]['status'] === 'progress' && $states === ['done', 'done', 'done', 'current', 'todo'], json_encode($states));
api('staff_update', 'POST', ['ref' => $reqRef, 'status' => 'done'], [], ['X-CSRF-Token: ' . $csrf], $jar);
$t = api('track', 'GET', null, ['ref' => $reqRef, 't' => $reqTok]);
check('آخر مرحلة: كل المراحل done ولها وقت', array_unique(array_column($t[1]['stages'], 'state')) === ['done'] && $t[1]['stages'][4]['at'] !== null);
api('staff_update', 'POST', ['ref' => $reqRef, 'status' => 'review'], [], ['X-CSRF-Token: ' . $csrf], $jar);
$t = api('track', 'GET', null, ['ref' => $reqRef, 't' => $reqTok]);
check('الرجوع لمرحلة أسبق يمسح أوقات اللاحقة', $t[1]['stages'][4]['at'] === null && $t[1]['stages'][2]['state'] === 'todo');
$aud = (int)$pdo->query("SELECT COUNT(*) FROM audit_log WHERE action='company_status'")->fetchColumn();
check('كل تغيير حالة مسجَّل في audit_log', $aud === 3, (string)$aud);
$sd = api('staff_download', 'GET', null, ['ref' => $cRef, 'n' => 2], [], $jar);
check('staff_download للموظف: مرفق png', $sd[0] === 200 && stripos($sd[3], 'attachment') !== false && stripos($sd[3], 'image/png') !== false);
$sd = api('staff_download', 'GET', null, ['ref' => $cRef, 'n' => 2], [], $jar2);
check('staff_download بحساب عادي: 403 JSON', $sd[0] === 403 && pureJson($sd));


/* بريد تغيّر الحالة وتأكيد الاستشارة وتعديلها وإلغاؤها */
echo "\nبريد تغيّر الحالة والإشعارات\n";
$before = count(sinkMails());
$tokMail = fn(string $to, string $ref, string $needle) => mailsTo($to, $needle);
$u0 = count(mailsTo('sara@example.com', 'تحديث على طلبك'));
$u = api('staff_update', 'POST', ['ref' => $reqRef, 'status' => 'contacted'], [], ['X-CSRF-Token: ' . $csrf], $jar);
$m = mailsTo('sara@example.com', 'تحديث على طلبك');
check('تغيير حالة الطلب: بريد «تحديث على طلبك» بالحالة الجديدة ورابط التتبع', $u[1]['ok'] && count($m) === $u0 + 1 && str_contains(end($m)['body'], 'تم التواصل') && str_contains(end($m)['body'], '/track/?ref=' . $reqRef . '&amp;t=' . $reqTok), $u[2]);
$u = api('staff_update', 'POST', ['ref' => $reqRef, 'status' => 'contacted'], [], ['X-CSRF-Token: ' . $csrf], $jar);
check('إعادة نفس الحالة لا ترسل بريدًا ثانيًا', count(mailsTo('sara@example.com', 'تحديث على طلبك')) === $u0 + 1);
api('staff_update', 'POST', ['ref' => $enRef, 'status' => 'review'], [], ['X-CSRF-Token: ' . $csrf], $jar);
$m = mailsTo('sara@example.com', 'An update on your request');
check('لغة الرسالة هي لغة مقدم الطلب المحفوظة (إنجليزي)', count($m) === 1 && str_contains($m[0]['body'], 'In review') && !preg_match('/\p{Arabic}/u', str_replace('سارة العتيبي', '', $m[0]['subject'] . $m[0]['body'])));
$u = api('staff_update', 'POST', ['ref' => $kRef, 'status' => 'confirmed'], [], ['X-CSRF-Token: ' . $csrf], $jar);
$m = mailsTo('k@example.com', 'تأكيد موعد استشارتك');
check('تأكيد موعد الاستشارة: بريد فيه الموعد', $u[1]['ok'] && count($m) === 1 && str_contains($m[0]['body'], longDate($day, 'ar')), $u[2]);
/* تعديل الموعد */
resetRate();
$newDay = dayOn([0, 1, 2, 3, 4], 9);
$u = api('staff_update', 'POST', ['ref' => $kRef, 'date' => $newDay, 'time' => 660], [], ['X-CSRF-Token: ' . $csrf], $jar);
$t = api('track', 'GET', null, ['ref' => $kRef, 't' => $kTok]);
$m = mailsTo('k@example.com', 'تعديل موعد استشارتك');
check('تعديل الموعد: يتغير في التتبع ويصل بريد بالموعدين القديم والجديد', $u[1]['ok'] && $t[1]['summary']['date'] === $newDay && $t[1]['summary']['time'] === 660
    && count($m) === 1 && str_contains($m[0]['body'], longDate($newDay, 'ar')) && str_contains($m[0]['body'], longDate($day, 'ar')), $u[2]);
$old = api('consult', 'POST', $consult);
check('الموعد القديم تحرر بعد التعديل (يُحجز من جديد)', $old[1]['ok'] === true, $old[2]);
$oldRef = $old[1]['ref'];
$u = api('staff_update', 'POST', ['ref' => $kRef, 'date' => $day, 'time' => 600], [], ['X-CSRF-Token: ' . $csrf], $jar);
check('التعديل إلى موعد محجوز: 409 slot_taken', $u[0] === 409 && $u[1]['code'] === 'slot_taken');
$u = api('staff_update', 'POST', ['ref' => $cRef, 'date' => $newDay, 'time' => 660], [], ['X-CSRF-Token: ' . $csrf], $jar);
check('تعديل موعد لغير الاستشارة: 400', $u[0] === 400);
/* الإلغاء */
$u = api('staff_update', 'POST', ['ref' => $kRef, 'status' => 'cancelled'], [], ['X-CSRF-Token: ' . $csrf], $jar);
$m = mailsTo('k@example.com', 'إلغاء موعد استشارتك');
$t = api('track', 'GET', null, ['ref' => $kRef, 't' => $kTok]);
check('إلغاء الاستشارة: بريد إلغاء وحالة cancelled بلا مرحلة حالية', $u[1]['ok'] && count($m) === 1 && $t[1]['status'] === 'cancelled' && !in_array('current', array_column($t[1]['stages'], 'state'), true), $u[2]);
resetRate();
$again = api('consult', 'POST', ['date' => $newDay, 'time' => 660, 'email' => 'again@example.com'] + $consult);
check('الموعد الملغى تحرر ويُحجز من جديد', $again[1]['ok'] === true, $again[2]);
$u = api('staff_update', 'POST', ['ref' => $kRef, 'status' => 'booked'], [], ['X-CSRF-Token: ' . $csrf], $jar);
check('لا يُعاد فتح استشارة ملغاة: 400', $u[0] === 400);
$u = api('staff_update', 'POST', ['ref' => $reqRef, 'status' => 'cancelled'], [], ['X-CSRF-Token: ' . $csrf], $jar);
check('إلغاء طلب خدمة غير مسموح: 400 bad_status', $u[0] === 400 && $u[1]['code'] === 'bad_status');
$f = api('staff_list', 'GET', null, ['id' => $id], [], $jar);
check('staff_list بمعرّف id (رابط الإشعار)', $f[1]['total'] === 1 && $f[1]['items'][0]['ref'] === $cRef);

/* الإشعارات داخل المنصة */
$staffIds = $pdo->query("SELECT id FROM users WHERE role IN ('mod','admin')")->fetchAll(PDO::FETCH_COLUMN);
$userId = (int)$pdo->query("SELECT id FROM users WHERE role='user'")->fetchColumn();
$subs = (int)$pdo->query('SELECT COUNT(*) FROM company_submissions')->fetchColumn();
$notifs = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id IN (" . implode(',', array_map('intval', $staffIds)) . ") AND type LIKE 'company\\_%'")->fetchColumn();
check('إشعار لكل موظف عن كل طلب وحجز ورسالة جديدة', $notifs === $subs * count($staffIds), "$notifs / " . $subs * count($staffIds));
$revId = (int)$pdo->query("SELECT id FROM users WHERE role='reviewer'")->fetchColumn();
check('لا إشعار لمراجع المحتوى ولا لحساب مستخدم عادي', (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$revId AND type LIKE 'company\\_%'")->fetchColumn() === 0);
check('لا إشعار لحساب مستخدم عادي', (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$userId")->fetchColumn() === 0);
$n = $pdo->query("SELECT * FROM notifications WHERE title LIKE '%$cRef%' LIMIT 1")->fetch();
check('الإشعار: عنوان واضح وبرابط /staff-requests.html?id=', $n && str_contains($n['title'], 'رسالة تواصل جديد') && $n['link'] === '/staff-requests.html?id=' . $id && !str_contains($n['body'] . $n['title'], '+971'), json_encode($n, JSON_UNESCAPED_UNICODE));

$digest = function (array $args = [], string $sendmail = null) use ($RUN, $sinkScript) {
    $cmd = 'php -d display_errors=0 -d sendmail_path=' . escapeshellarg($sendmail ?? $sinkScript) . ' ' . escapeshellarg("$RUN/api/cron-company-digest.php") . ' ' . implode(' ', $args) . ' 2>&1';
    return trim((string)shell_exec($cmd));
};

/* ---------- إصلاحات المراجعة ---------- */
echo "\nإصلاحات المراجعة\n";
/* 2) الاسم */
resetRate();
foreach (['http://spam.example', 'www.spam.example', 'ali@spam.com', 'Ali 123', 'علي ١٢٣', 'visit spam.com now', 'HTTPS//x'] as $badName) {
    $a = api('request', 'POST', ['name' => $badName] + $valid);
    $b = api('contact', 'POST', ['name' => $badName] + $contact);
    $c = api('consult', 'POST', ['name' => $badName] + $consult);
    check("اسم مرفوض في الأنواع الثلاثة: $badName", $a[1]['code'] === 'bad_name' && $b[1]['code'] === 'bad_name' && $c[1]['code'] === 'bad_name' && $a[0] === 400);
}
check('أسماء عادية مقبولة (بحرف نقطة وشرطة)', (function () use ($valid) { resetRate(); return api('request', 'POST', ['name' => "Mary-Anne O'Neil Jr.", 'email' => 'mary@example.com', 'phone' => '+14155550101'] + $valid)[1]['ok'] === true; })());
/* 8) البريد */
foreach (['a..b@example.com', '"x y"@example.com', 'a@b', 'a@example', 'a@-example.com', 'a@example.c', 'ü@example.com'] as $e) {
    check("بريد مرفوض: $e", api('request', 'POST', ['email' => $e] + $valid)[1]['code'] === 'bad_email');
}
/* 5) الموافقة في contact */
resetRate();
$r = api('contact', 'POST', ['consent' => ''] + $contact);
$r2c = api('contact', 'POST', array_diff_key($contact, ['consent' => 1]));
check('contact بلا موافقة: 400 consent_required', $r[0] === 400 && $r[1]['code'] === 'consent_required' && $r2c[1]['code'] === 'consent_required' && ($r[1]['field'] ?? '') === 'consent', $r[2]);
check('request بلا موافقة يبقى مقبولًا', api('request', 'POST', ['email' => 'nc@example.com', 'phone' => '+966500000771'] + array_diff_key($valid, ['consent' => 1]))[1]['ok'] === true);
/* 1) حدود البريد والجوال والاستشارات المعلّقة */
resetRate();
$ok = 0; $last = null;
for ($i = 0; $i < 6; $i++) { $last = api('contact', 'POST', ['email' => 'same@example.com', 'phone' => '+97150200010' . $i] + $contact); $ok += $last[1]['ok'] ? 1 : 0; }
check('5 معاملات لكل بريد في اليوم ثم 429', $ok === 5 && $last[0] === 429 && $last[1]['code'] === 'rate_limited', $ok . ' ' . $last[2]);
resetRate();
$ok = 0;
for ($i = 0; $i < 6; $i++) { $last = api('contact', 'POST', ['email' => "ph$i@example.com", 'phone' => '+971503000001'] + $contact); $ok += $last[1]['ok'] ? 1 : 0; }
check('5 معاملات لكل جوال في اليوم ثم 429', $ok === 5 && $last[0] === 429, $ok . ' ' . $last[2]);
resetRate();
$cday = dayOn([0, 1, 2, 3, 4], 12); $caps = [];
foreach ([540, 600, 660, 840] as $tm) { resetRate(); $caps[] = api('consult', 'POST', ['email' => 'cap@example.com', 'phone' => '+966500000555', 'date' => $cday, 'time' => $tm, 'dur' => 's'] + $consult); }
check('3 استشارات معلّقة للبريد ثم الرابعة 429 consult_limit', $caps[0][1]['ok'] && $caps[1][1]['ok'] && $caps[2][1]['ok'] && $caps[3][0] === 429 && $caps[3][1]['code'] === 'consult_limit', $caps[3][2]);
$stf = api('staff_update', 'POST', ['ref' => $caps[0][1]['ref'], 'status' => 'confirmed'], [], ['X-CSRF-Token: ' . $csrf], $jar);
resetRate();
$cap5 = api('consult', 'POST', ['email' => 'cap@example.com', 'phone' => '+966500000555', 'date' => $cday, 'time' => 840, 'dur' => 's'] + $consult);
check('بعد تأكيد إحداها يُسمح بحجز جديد (المعدود booked فقط)', $stf[1]['ok'] && $cap5[1]['ok'] === true, $cap5[2]);
check('IPv6: العناوين في /64 واحدة تأخذ مفتاحًا واحدًا', companyIpKeyFor('2001:db8:1:2:aaaa::1') === companyIpKeyFor('2001:db8:1:2:bbbb:cccc:dddd:9') && companyIpKeyFor('2001:db8:1:3::1') !== companyIpKeyFor('2001:db8:1:2::1') && strlen(companyIpKeyFor('2001:db8::1')) <= 45);
check('IPv4 يبقى كما هو', companyIpKeyFor('203.0.113.7') === '203.0.113.7');
/* 3) مسار المرفقات */
$def = (string)shell_exec('php -r ' . escapeshellarg('define("COMPANY_API",1); require "' . $ROOT . '/api/company-lib.php"; require "' . $ROOT . '/api/company-files.php"; echo companyUploadDir();'));
check('الدالة بلا ثوابت الإعداد تعطي dirname(api)/storage/company-uploads', $def === $ROOT . '/storage/company-uploads', $def);
$ud = $uploadDirTest;
rename($ud, $ud . '.bak'); file_put_contents($ud, 'not a dir');
resetRate();
$r = api('request', 'POST', ['email' => 'st1@example.com', 'phone' => '+966500000901'] + $valid + ['file' => new CURLFile($pdf, 'application/pdf', 'a.pdf')]);
$r2s = api('request', 'POST', ['email' => 'st2@example.com', 'phone' => '+966500000902'] + $valid);
unlink($ud); rename($ud . '.bak', $ud);
check('المجلد غير قابل للكتابة: 500 storage (لا 503 كي لا يستبدله LiteSpeed بصفحة HTML) برسالة واضحة وJSON سليم', $r[0] === 500 && $r[1]['code'] === 'storage' && pureJson($r) && $r[1]['error'] !== '', $r[2]);
check('وطلب بلا مرفق لا يتأثر', $r2s[1]['ok'] === true);
check('لم يُحفظ شيء من الطلب الفاشل', (int)$pdo->query("SELECT COUNT(*) FROM company_submissions WHERE email='st1@example.com'")->fetchColumn() === 0);
check('مجلد المرفقات فيه .htaccess يمنع الوصول', is_file($ud . '/.htaccess') && str_contains((string)file_get_contents($ud . '/.htaccess'), 'Require all denied'));
/* 4) الرد أولًا ثم البريد، وتطبيع الأسطر */
resetRate();
$long = str_repeat('ا', 1000);
$r = api('request', 'POST', ['email' => 'long@example.com', 'phone' => '+966500000903', 'details' => $long] + $valid);
check('الرد يحمل Content-Length وConnection: close', stripos($r[3], 'Content-Length:') !== false && stripos($r[3], 'Connection: close') !== false && $r[1]['ok'] === true);
$mm = mailsTo('long@example.com', '', 1);
$body = $mm[0]['body'] ?? '';
$maxLine = 0; foreach (preg_split('/\r?\n/', $body) as $ln) { $maxLine = max($maxLine, strlen($ln)); }
check('بريد التأكيد يصل بعد الرد', count($mm) === 1);
for ($i = 0; $i < 40; $i++) { $tm = mailsTo('team@example.test'); $teamLong = array_values(array_filter($tm, fn($m) => str_contains($m['body'], str_repeat('ا', 100)))); if ($teamLong) { break; } usleep(100000); }
$maxT = 0; foreach ($teamLong ? preg_split('/\r?\n/', $teamLong[0]['body']) : [] as $ln) { $maxT = max($maxT, strlen($ln)); }
check('بريد الفريق بنص طويل بلا مسافات: لا سطر فوق 900 بايت', $teamLong && $maxT > 0 && $maxT <= 900, (string)$maxT);
check('أسطر بريد المستخدم لا تتجاوز 900 بايت', $maxLine <= 900);
$norm = companyMailBody("<p>" . str_repeat('كلمة ', 600) . "</p><table><tr><td>x</td></tr></table>\n<p>b</p>" . str_repeat('x', 2500));
$bad = false; foreach (explode("\r\n", $norm) as $ln) { if (strlen($ln) > 900) { $bad = true; } }
check('companyMailBody: نهايات \r\n فقط وأسطر قصيرة', !preg_match('/(?<!\r)\n/', $norm) && !$bad && substr_count($norm, "\r\n") >= 5);
/* 12) الجداول لا تُنشأ في كل طلب، وتُنشأ عند الغياب */
$pdo->exec('DROP TABLE company_digest');
resetRate();
$r = api('slots', 'GET', null, ['dur' => 's', 'month' => $month]);
check('غياب جدول: يُنشأ تلقائيًا والطلب ينجح', $r[0] === 200 && (int)$pdo->query("SHOW TABLES LIKE 'company_digest'")->rowCount() === 1);
/* 13) التقرير والفريق */
check('حد الدوام: الأربعاء 08:00 يرجع إلى الاثنين 08:00', (function () use ($riyadh) {
    $now = (new DateTimeImmutable('2026-12-23 08:00', $riyadh))->getTimestamp();   // الأربعاء
    return companyWorkCutoff($now) === (new DateTimeImmutable('2026-12-21 08:00', $riyadh))->getTimestamp();
})());
check('حد الدوام: الأحد 08:00 يتخطى الجمعة والسبت (الأربعاء)', (function () use ($riyadh) {
    $now = (new DateTimeImmutable('2026-12-27 08:00', $riyadh))->getTimestamp();   // الأحد
    return companyWorkCutoff($now) === (new DateTimeImmutable('2026-12-23 08:00', $riyadh))->getTimestamp();
})());
resetRate();
$fut = api('consult', 'POST', ['email' => 'mv@example.com', 'phone' => '+966500000777', 'date' => dayOn([0, 1, 2, 3, 4], 14), 'time' => 540, 'dur' => 'm'] + $consult);
$mvRef = $fut[1]['ref'];
$fri = dayOn([5], 14);
$u = api('staff_update', 'POST', ['ref' => $mvRef, 'date' => $fri, 'time' => 1200, 'status' => 'confirmed'], [], ['X-CSRF-Token: ' . $csrf], $jar);
$t = api('track', 'GET', null, ['ref' => $mvRef, 't' => $fut[1]['token']]);
$mv = mailsTo('mv@example.com');
check('الفريق يعدّل لأي موعد مستقبلي (جمعة 20:00 خارج الدوام)', $u[1]['ok'] === true && $t[1]['summary']['date'] === $fri && $t[1]['summary']['time'] === 1200, $u[2]);
$mvMails = array_values(array_filter($mv, fn($m) => str_contains($m['subject'], 'تعديل موعد')));
check('تغيّر الحالة والموعد معًا: بريد واحد يجمعهما', count($mvMails) === 1 && str_contains($mvMails[0]['body'], 'مؤكد') && str_contains($mvMails[0]['body'], longDate($fri, 'ar')) && count(array_filter($mv, fn($m) => str_contains($m['subject'], 'تحديث على طلبك') || str_contains($m['subject'], 'تأكيد موعد'))) === 0);
$u = api('staff_update', 'POST', ['ref' => $mvRef, 'date' => '2020-01-05', 'time' => 600], [], ['X-CSRF-Token: ' . $csrf], $jar);
check('الموعد الماضي مرفوض: 409', $u[0] === 409);
$u = api('staff_update', 'POST', ['ref' => $mvRef, 'date' => $fri, 'time' => 1400], [], ['X-CSRF-Token: ' . $csrf], $jar);
check('موعد يتجاوز منتصف الليل مرفوض: 400 bad_time', $u[0] === 400 && $u[1]['code'] === 'bad_time', $u[2]);
/* 9) سباق staff_update: إلغاءان متزامنان يعطيان بريد إلغاء واحدًا */
resetRate();
$rc = api('consult', 'POST', ['email' => 'race@example.com', 'phone' => '+966500000778', 'date' => dayOn([0, 1, 2, 3, 4], 16), 'time' => 540, 'dur' => 's'] + $consult);
$mh = curl_multi_init(); $hs = [];
for ($i = 0; $i < 4; $i++) {
    $ch = curl_init($base . '/api/company.php?action=staff_update');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_COOKIEFILE => $jar,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf], CURLOPT_POSTFIELDS => json_encode(['ref' => $rc[1]['ref'], 'status' => 'cancelled'])]);
    curl_multi_add_handle($mh, $ch); $hs[] = $ch;
}
do { curl_multi_exec($mh, $active); curl_multi_select($mh, 0.2); } while ($active);
$oks = 0; foreach ($hs as $ch) { $j = json_decode((string)curl_multi_getcontent($ch), true); if (($j['ok'] ?? false) === true) { $oks++; } }
usleep(300000);
check('4 إلغاءات متزامنة: بريد إلغاء واحد فقط', $oks === 4 && count(mailsTo('race@example.com', 'إلغاء موعد استشارتك')) === 1, "ok=$oks mails=" . count(mailsTo('race@example.com', 'إلغاء موعد استشارتك')));
/* 13) سقف 30 سطرًا في التقرير */
$ins = $pdo->prepare("INSERT INTO company_submissions (kind,ref,token,status,lang,name,phone,email,body,consent,created_at,updated_at) VALUES ('contact',?,?, 'received','ar','اسم تجريبي','+966500009999','bulk@example.com','نص تجريبي طويل كفاية',1,NOW(),NOW())");
for ($i = 0; $i < 60; $i++) { $ins->execute([sprintf('WSL-C-2026-9%03d', $i), md5("bulk$i")]); }
$out = $digest(['--print']);
$newCount = (int)$pdo->query("SELECT COUNT(*) FROM company_submissions WHERE created_at >= UTC_TIMESTAMP() - INTERVAL 24 HOUR AND status <> 'cancelled'")->fetchColumn();
$firstList = explode('استشارات خلال 48 ساعة', explode('معلّق بلا معالجة', $out)[0])[0];
check('التقرير: 30 سطرًا كحد أعلى لكل قائمة مع «و N أخرى»', $newCount > 30 && str_contains($out, 'و ' . ($newCount - 30) . ' أخرى') && substr_count($firstList, 'WSL-') === 30, "$newCount " . substr_count($firstList, 'WSL-'));
$pdo->exec("DELETE FROM company_submissions WHERE email='bulk@example.com'");

/* ---------- حد المعدّل ---------- */
echo "\nحد المعدّل\n";
resetRate();
$codes = [];
for ($i = 0; $i < 8; $i++) { $codes[] = api('contact', 'POST', ['email' => "lim$i@example.com", 'phone' => '+97150100010' . $i] + $contact)[0]; }
check('6 إرسالات في الساعة ثم 429', array_slice($codes, 0, 6) === array_fill(0, 6, 200) && $codes[6] === 429 && $codes[7] === 429, implode(',', $codes));
$r = api('contact', 'POST', ['email' => 'lim9@example.com', 'phone' => '+971501000199'] + $contact);
check('رد 429 بصيغة JSON مع code', $r[0] === 429 && $r[1]['code'] === 'rate_limited' && pureJson($r));
$r = api('slots', 'GET', null, ['dur' => 's', 'month' => $month]);
check('القراءة لا تُحجب بحد الإرسال', $r[0] === 200);
resetRate();
$last = 0;
for ($i = 0; $i < 33; $i++) { $last = api('track', 'GET', null, ['ref' => $reqRef, 't' => str_repeat('d', 32)])[0]; }
check('تخمين الرموز: يُحجب بعد 30 محاولة فاشلة (429)', $last === 429, (string)$last);
resetRate();
$r = call('POST', '/api/company.php?action=contact', str_repeat('x', 70000), ['Content-Type: application/json']);
check('جسم JSON أكبر من 64KB: 413', $r[0] === 413 && $r[1]['code'] === 'too_large' && pureJson($r), $r[2]);

/* ---------- البريد ---------- */
echo "\nالبريد\n";
foreach (['mail', 'files', 'actions'] as $l) { require_once "$ROOT/api/company-$l.php"; }
$evil = ['kind' => 'request', 'ref' => 'WSL-R-2026-0001', 'token' => str_repeat('a', 32), 'lang' => 'en', 'name' => "<script>alert(1)</script>\r\nBcc: x@y.com",
         'phone' => '+966501234567', 'email' => 'a@b.com', 'gender' => null, 'body' => "<img src=x onerror=alert(1)>\nسطر"];
$data = ['capacity' => 'company', 'company_en' => '<b>Co</b>', 'company_ar' => null, 'country' => 'sa', 'city' => '"><svg>', 'service' => 'dev'];
[$sub, $html] = companyBuildTeamMail($evil, $data, null, [['orig_name' => '<x>.pdf', 'size' => 2048]]);
check('بريد الفريق: لا وسوم خام من إدخال المستخدم', !preg_match('/<script|<img src=x|<svg|<b>Co/i', $html) && str_contains($html, '&lt;script&gt;'));
check('بريد الفريق: الموضوع بلا سطر جديد ويحوي المرجع', !preg_match('/[\r\n]/', $sub) && str_contains($sub, 'WSL-R-2026-0001'));
check('بريد الفريق بلا رمز التتبع ويحوي رابط شاشة الفريق', !str_contains($html, str_repeat('a', 32)) && str_contains($html, 'staff-requests.html?ref=WSL-R-2026-0001'));
[$sub, $html] = companyBuildUserMail($evil);
check('بريد المستخدم (إنجليزي): رابط /en/track/ بالمرجع والرمز وبلا حرف عربي', str_contains($html, '/en/track/?ref=WSL-R-2026-0001&amp;t=' . str_repeat('a', 32)) && !preg_match('/\p{Arabic}/u', $html . $sub), $html);
check('بريد المستخدم: الاسم مرمَّز والموضوع بلا سطر جديد', !str_contains($html, '<script') && !preg_match('/[\r\n]/', $sub));
[$sub, $html] = companyBuildUserMail(['lang' => 'ar'] + $evil, null);
check('بريد المستخدم (عربي): رابط /track/', str_contains($html, '/track/?ref=WSL-R-2026-0001') && !str_contains($html, '/en/track/'));
check('لا شرطات طويلة أو قصيرة في أي نص بريد', !preg_match('/[\x{2013}\x{2014}]/u', $html . $sub . json_encode(COMPANY_STRINGS, JSON_UNESCAPED_UNICODE)));


/* ---------- التقرير اليومي ---------- */
echo "\nالتقرير اليومي (cron-company-digest.php)\n";
$web = call('GET', '/api/cron-company-digest.php');
check('عبر HTTP بلا مفتاح: 403 صامتة', $web[0] === 403 && $web[2] === '');
$web = call('GET', '/api/cron-company-digest.php?key=guess');
check('عبر HTTP بمفتاح خاطئ: 403', $web[0] === 403);
/* ننقل حجزًا إلى ما بعد 30 ساعة، ونقدّم طلبًا قديمًا سبعة أيام */
$nowR = new DateTimeImmutable('now +30 hours', $riyadh);
$pdo->prepare("UPDATE company_submissions SET slot_date=?, slot_start=? WHERE ref=?")->execute([$nowR->format('Y-m-d'), (int)$nowR->format('G') * 60, $oldRef]);
$pdo->prepare("UPDATE company_submissions SET created_at = created_at - INTERVAL 7 DAY WHERE ref=?")->execute([$enRef]);
$pdo->prepare("UPDATE company_submissions SET status='received' WHERE ref=?")->execute([$enRef]);
$out = $digest(['--print']);
check('--print: يعرض الجديد والاستشارة القريبة والمعلّق ولا يرسل', str_contains($out, 'الجديد خلال آخر 24 ساعة') && str_contains($out, 'استشارات خلال 48 ساعة') && str_contains($out, 'معلّق بلا معالجة') && str_contains($out, $oldRef) && str_contains($out, $enRef), $out);
check('--print لا يحجز اليوم', (int)$pdo->query('SELECT COUNT(*) FROM company_digest')->fetchColumn() === 0);
$mailsBefore = count(mailsTo('team@example.test', 'تقرير صفحة الشركة اليومي'));
$out = $digest();
$mm = mailsTo('team@example.test', 'تقرير صفحة الشركة اليومي');
check('الإرسال الفعلي: sent وبريد واحد للفريق بالعربية فيه روابط الشاشة', str_starts_with($out, 'sent') && count($mm) === $mailsBefore + 1 && str_contains(end($mm)['body'], 'staff-requests.html?id=') && str_contains(end($mm)['body'], 'dir="rtl"'), $out);
$out = $digest();
check('تشغيل ثانٍ في اليوم نفسه: لا إرسال مزدوج', $out === 'already sent today' && count(mailsTo('team@example.test', 'تقرير صفحة الشركة اليومي')) === $mailsBefore + 1, $out);
check('صف واحد في company_digest لليوم', (int)$pdo->query('SELECT COUNT(*) FROM company_digest')->fetchColumn() === 1);
$pdo->exec('DELETE FROM company_digest');
$out = $digest([], '/bin/false');
check('فشل الإرسال: يُبلَّغ failed ويُفرَّغ الحجز ليُعاد لاحقًا', str_ends_with($out, 'failed') && (int)$pdo->query('SELECT COUNT(*) FROM company_digest')->fetchColumn() === 0, $out);
$out = $digest();
check('إعادة المحاولة بعد الفشل تنجح', str_starts_with($out, 'sent'), $out);
$pdo->exec('DELETE FROM company_digest');
foreach (['company_files', 'company_stages', 'company_submissions'] as $t) { $pdo->exec("DELETE FROM $t"); }
$n0 = count(sinkMails());
$out = $digest();
check('لا جديد ولا معلّق: لا يرسل شيئًا ويطبع «no news»', $out === 'no news' && count(sinkMails()) === $n0, $out);

/* ---------- الدولة والمدينة بحسب الصفة ---------- */
echo "\nالدولة والمدينة (فرد وشركة)\n";
$noEmpty = fn(string $json) => !preg_match('/"(country|city|company|company_ar|company_en)":(null|"")/u', $json) && !str_contains($json, 'null');
$mkReq = fn(array $o) => $o + $valid;
$base0 = ['capacity' => 'self'];
$cases = [];
foreach ([
    'self'   => ['email' => 'cc-self@example.com', 'phone' => '+966502220001', 'capacity' => 'self', 'company_ar' => '', 'company_en' => '', 'country' => null, 'city' => null],
    'ae'     => ['email' => 'cc-ae@example.com', 'phone' => '+971502220002', 'capacity' => 'company', 'country' => 'ae', 'city' => null],
    'sa'     => ['email' => 'cc-sa@example.com', 'phone' => '+966502220003', 'capacity' => 'company', 'country' => 'sa', 'city' => 'جدة'],
] as $k => $o) {
    resetRate();
    $body = array_filter($o + $valid, fn($v) => $v !== null);
    if ($k === 'self') { unset($body['company_ar'], $body['company_en']); } else { $body['company_en'] = 'Example Co'; }
    $r = api('request', 'POST', $body);
    $cases[$k] = [$r, $body];
}
[$rs, $bs] = $cases['self'];
check('فرد بلا country ولا city ولا شركة: يُقبل', $rs[0] === 200 && $rs[1]['ok'] === true && !isset($bs['country']) && !isset($bs['city']), $rs[2]);
$ts = api('track', 'GET', null, ['ref' => $rs[1]['ref'], 't' => $rs[1]['token']]);
check('تتبع الفرد: لا مفاتيح country/city/company ولا null ظاهر', $ts[1]['ok'] === true && $noEmpty(json_encode($ts[1]['summary'])) && !array_key_exists('country', $ts[1]['summary']) && !array_key_exists('city', $ts[1]['summary']), $ts[2]);
$ls = api('staff_list', 'GET', null, ['q' => $rs[1]['ref']], [], $jar);
$itS = $ls[1]['items'][0] ?? [];
check('شاشة الفريق (بيانات الفرد): بلا country/city فارغة', ($itS['ref'] ?? '') === $rs[1]['ref'] && !isset($itS['data']['country']) && !isset($itS['data']['city']), $ls[2]);
$tmS = mailsTo('team@example.test', $rs[1]['ref'], 1); $usS = mailsTo('cc-self@example.com', $rs[1]['ref'], 1);
check('بريد الفريق للفرد: لا صف دولة ولا ومدينة ولا null', count($tmS) === 1 && !str_contains($tmS[0]['body'], 'الدولة') && !str_contains($tmS[0]['body'], 'null') && !str_contains($tmS[0]['body'], ' / ') && !str_contains($tmS[0]['body'], 'الشركة بال'), $tmS[0]['body'] ?? '');
check('بريد مقدم الفرد: بلا null ولا فراغ ظاهر', count($usS) === 1 && !str_contains($usS[0]['body'], 'null'));
[$ra] = $cases['ae'];
check('شركة إماراتية بلا مدينة: تُقبل', $ra[0] === 200 && $ra[1]['ok'] === true, $ra[2]);
$ta = api('track', 'GET', null, ['ref' => $ra[1]['ref'], 't' => $ra[1]['token']]);
check('تتبع الشركة الإماراتية: country=ae وبلا مفتاح city ولا null', ($ta[1]['summary']['country'] ?? '') === 'ae' && !array_key_exists('city', $ta[1]['summary']) && $noEmpty(json_encode($ta[1]['summary'])), $ta[2]);
$tmA = mailsTo('team@example.test', $ra[1]['ref'], 1);
check('بريد الفريق: «الإمارات العربية المتحدة» بالاسم لا برمز AE ولا « / » ولا null', count($tmA) === 1 && str_contains($tmA[0]['body'], 'الإمارات العربية المتحدة') && !str_contains($tmA[0]['body'], 'AE') && !str_contains($tmA[0]['body'], ' / ') && !str_contains($tmA[0]['body'], 'null'), $tmA[0]['body'] ?? '');
[$rsa] = $cases['sa'];
$tmSa = mailsTo('team@example.test', $rsa[1]['ref'], 1);
check('شركة سعودية بمدينة: تُقبل والبريد «المملكة العربية السعودية، جدة»', $rsa[1]['ok'] === true && count($tmSa) === 1 && str_contains($tmSa[0]['body'], 'المملكة العربية السعودية، جدة'), $rsa[2]);
resetRate();
$x = api('request', 'POST', ['city' => ''] + $valid);
check('شركة سعودية بلا مدينة: 400 bad_city', $x[0] === 400 && $x[1]['code'] === 'bad_city' && ($x[1]['field'] ?? '') === 'city', $x[2]);
$bodyNoCity = $valid; unset($bodyNoCity['city']);
$x = api('request', 'POST', $bodyNoCity);
check('شركة سعودية بلا حقل city أصلًا: 400 bad_city', $x[0] === 400 && $x[1]['code'] === 'bad_city', $x[2]);
$bodyNoCountry = $valid; unset($bodyNoCountry['country']);
$x = api('request', 'POST', $bodyNoCountry);
check('شركة بلا country: 400 bad_country', $x[0] === 400 && $x[1]['code'] === 'bad_country' && ($x[1]['field'] ?? '') === 'country', $x[2]);
$x = api('request', 'POST', ['country' => 'zz'] + $valid);
check('شركة بدولة خارج القائمة المعتمدة: 400 bad_country', $x[0] === 400 && $x[1]['code'] === 'bad_country', $x[2]);
$x = api('request', 'POST', ['country' => 'kw', 'city' => 'س'] + $valid);
check('مدينة اختيارية لكن مرفوضة إن قصرت (حرف واحد): 400 bad_city', $x[0] === 400 && $x[1]['code'] === 'bad_city', $x[2]);
resetRate();
$x = api('request', 'POST', ['country' => 'xx', 'city' => '', 'email' => 'cc-xx@example.com', 'phone' => '+966502220009'] + $valid);
check('«دولة أخرى» xx بلا مدينة: تُقبل', $x[1]['ok'] === true, $x[2]);
resetRate();
$x = api('request', 'POST', ['capacity' => 'self', 'country' => 'zz', 'city' => '?', 'email' => 'cc-self2@example.com', 'phone' => '+966502220010'] + $valid);
$lx = api('staff_list', 'GET', null, ['q' => $x[1]['ref'] ?? 'none'], [], $jar);
check('فرد أرسل country/city بالخطأ: تُتجاهل وتُحفظ فارغة', $x[1]['ok'] === true && !isset($lx[1]['items'][0]['data']['country']) && !isset($lx[1]['items'][0]['data']['city']), $x[2]);
$stRaw = (string)file_get_contents("$ROOT/staff-requests.html");
check('شاشة الفريق: اسم الدولة بدل الرمز (لا toUpperCase على الدولة) وبالعربية والإنجليزية', !str_contains($stRaw, "toUpperCase() + ' / '") && str_contains($stRaw, "sa: 'المملكة العربية السعودية'") && str_contains($stRaw, "sa: 'Saudi Arabia'") && str_contains($stRaw, "t('co')[d.country]"));
check('شاشة الفريق: لا «الموافقة: لا» لطلب الخدمة بلا خانة موافقة', str_contains($stRaw, "if (it.kind !== 'request' || it.consent) pair(dl, t('consent')"));

/* ---------- بنود إضافية: تقنيع الجوال والبريد، اللغة المبكرة، شاشة الفريق ---------- */
echo "\nتقنيع الجوال والبريد في التتبع\n";
resetRate();
$mr = api('request', 'POST', ['email' => 'Sara.Mask@Example.com', 'phone' => '+966501234567'] + $valid);
$mc = api('consult', 'POST', ['email' => 'khalid.mask@example.org', 'phone' => '+966555000111', 'date' => dayOn([0, 1, 2, 3, 4], 33), 'time' => 600, 'dur' => 'm'] + $consult);
$mt = api('contact', 'POST', ['email' => 'omar.mask@example.com', 'phone' => '+971501234567'] + $contact);
foreach ([['request', $mr, '+966 5• ••• ••67', 's•••@example.com', '501234567', 'Sara.Mask'], ['consult', $mc, '+966 5• ••• ••11', 'k•••@example.org', '555000111', 'khalid.mask'],
          ['contact', $mt, '+971 5• ••• ••67', 'o•••@example.com', '501234567', 'omar.mask']] as [$kd2, $rr, $ph, $em, $rawPh, $rawEm]) {
    $tt = api('track', 'GET', null, ['ref' => $rr[1]['ref'] ?? 'x', 't' => $rr[1]['token'] ?? 'x']);
    check("تتبع $kd2: summary.phone وsummary.email مقنَّعان بالصيغة المتفق عليها", ($tt[1]['summary']['phone'] ?? '') === $ph && ($tt[1]['summary']['email'] ?? '') === $em, $tt[2]);
    check("تتبع $kd2: لا جوال ولا بريد كاملان في أي موضع من الرد", !str_contains($tt[2], $rawPh) && !str_contains(strtolower($tt[2]), strtolower($rawEm)) && !preg_match('/\+\d{9,}/', $tt[2]), $tt[2]);
}
check('دوال التقنيع: أرقام دول مختلفة وبريد بحرف واحد', companyMaskPhone('+201012345678') === '+20 10 ••• •••78' && companyMaskPhone('+14155552671') === '+1 41 5•• •••71'
    && companyMaskPhone('+9665') === '' && companyMaskEmail('a@gmail.com') === 'a•••@gmail.com' && companyMaskEmail('نورة@gmail.com') === 'ن•••@gmail.com' && companyMaskEmail('bad') === '');

echo "\nاللغة المبكرة\n";
$langErr = function (string $query, array $headers, $body = null, string $method = 'GET'): array { return call($method, '/api/company.php?' . $query, $body, $headers); };
$e1 = $langErr('action=nope', ['Accept-Language: en-US,en;q=0.9,ar;q=0.8']);
$e2 = $langErr('action=nope&lang=ar', ['Accept-Language: en-US,en;q=0.9']);
$e3 = $langErr('action=nope', []);
$e4 = $langErr('action=nope', ['Accept-Language: ar-SA,ar;q=0.9,en;q=0.5']);
$e5 = $langErr('action=nope&lang=en', ['Accept-Language: ar']);
check('Accept-Language إنجليزية بلا lang: خطأ بالإنجليزية', $e1[0] === 400 && !preg_match('/\p{Arabic}/u', $e1[1]['error']), $e1[2]);
check('lang=ar يغلب Accept-Language الإنجليزية', preg_match('/\p{Arabic}/u', $e2[1]['error']) === 1, $e2[2]);
check('بلا lang ولا Accept-Language أو بعربية: عربي', preg_match('/\p{Arabic}/u', $e3[1]['error']) === 1 && preg_match('/\p{Arabic}/u', $e4[1]['error']) === 1);
check('lang=en يغلب Accept-Language العربية', !preg_match('/\p{Arabic}/u', $e5[1]['error']), $e5[2]);
$e6 = call('POST', '/api/company.php?action=contact', ['type' => 'zz'], ['Accept-Language: en']);
$e7 = call('POST', '/api/company.php?action=contact', ['type' => 'zz', 'lang' => 'ar'], ['Accept-Language: en']);
check('جسم JSON بلا lang يتبع Accept-Language، ومع lang يتبعه', !preg_match('/\p{Arabic}/u', $e6[1]['error'] ?? 'ا') && preg_match('/\p{Arabic}/u', $e7[1]['error'] ?? '') === 1, $e6[2] . $e7[2]);

echo "\nشاشة الفريق: الأعطال والدخول والاتجاه\n";
$sh = (string)file_get_contents("$ROOT/staff-requests.html");
check('شاشة الفريق: صندوق خطأ ظاهر مع زر إعادة المحاولة، خارج #app المخفي', preg_match('/<\/section>\s*<section class="box" id="fatalBox" hidden>.*?id="retryBtn"/s', $sh) === 1
    && str_contains($sh, "function showFatal") && substr_count($sh, 'showFatal(') >= 3 && str_contains($sh, "retry: 'إعادة المحاولة'") && str_contains($sh, "retry: 'Try again'"));
check('شاشة الفريق: لا تُكتب أخطاء التحميل في #err المخفي', !str_contains($sh, "if (mine === seq) note('err'") && str_contains($sh, ".catch(function () { if (mine === seq) showFatal(t('net')); })"));
check('شاشة الفريق: رسائل الدخول محلية بحسب الحالة 401/429/5xx بلا استعمال j.error من auth.php',
    str_contains($sh, "r.status === 401 ? t('loginBad')") && str_contains($sh, "r.status === 429 ? t('loginMany')") && str_contains($sh, "r.status >= 500 ? t('srvErr')") && !str_contains($sh, "j.error || t('badLogin')")
    && str_contains($sh, "loginBad: 'The email or password is incorrect.'") && str_contains($sh, "loginBad: 'البريد أو كلمة المرور غير صحيحة.'"));
check('شاشة الفريق: نص الطلب dir=auto', str_contains($sh, "tx.dir = 'auto'"));

/* ---------- مراجعة أخيرة: الجلسة والأقفال والمرفقات وidem والأسماء والصلاحيات ---------- */
echo "\nمراجعة أخيرة\n";
/* (1) الجلسة لا تحجز طلب الزائر التالي أثناء إرسال البريد البطيء */
$slowMail = sys_get_temp_dir() . '/company-slowmail-' . getmypid() . '.sh';
file_put_contents($slowMail, "#!/bin/sh\nsleep 4\ncat >/dev/null\n"); chmod($slowMail, 0755);
$port3 = $port + 2;
$server3 = proc_open(['php', '-d', 'sendmail_path=' . $slowMail, '-d', 'display_errors=0', '-d', 'post_max_size=40M', '-S', "127.0.0.1:$port3", '-t', $RUN],
    [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p3, $RUN, ['PHP_CLI_SERVER_WORKERS' => '8', 'PATH' => getenv('PATH')]);
register_shutdown_function(function () use (&$server3, $slowMail) { if (is_resource($server3)) { proc_terminate($server3); proc_close($server3); } @unlink($slowMail); });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $port3)) { break; } usleep(100000); }
$keep = $base; $base = "http://127.0.0.1:$port3";
resetRate();
$jarV = tempnam(sys_get_temp_dir(), 'cj');
call('GET', '/api/company.php?action=slots&dur=s&month=' . gmdate('Y-m'), null, [], $jarV);   // يُصدر كوكي الجلسة
$t0 = microtime(true);
$sub = api('request', 'POST', ['email' => 'sess1@example.com', 'phone' => '+966503330001'] + $valid, [], [], $jarV);
$tSub = microtime(true) - $t0;
$t1 = microtime(true);
$trk = api('track', 'GET', null, ['ref' => $sub[1]['ref'] ?? 'x', 't' => $sub[1]['token'] ?? 'x'], [], $jarV);
$tTrk = microtime(true) - $t1;
check('الجلسة: الرد على الإرسال فوري رغم بطء البريد (4 ثوانٍ لكل رسالة)', ($sub[1]['ok'] ?? false) === true && $tSub < 2.5, sprintf('%.2fs', $tSub));
check('الجلسة: طلب التتبع التالي بالكوكي نفسه لا ينتظر انتهاء إرسال البريد', ($trk[1]['ok'] ?? false) === true && $tTrk < 2.0, sprintf('%.2fs', $tTrk));
/* الفريق: تعديل حالة ببريد بطيء لا يحجز قائمة الفريق في تبويب آخر بالجلسة نفسها */
$jarS = tempnam(sys_get_temp_dir(), 'cj');
call('POST', '/api/auth.php', ['action' => 'login', 'email' => 'staff-test@example.com', 'password' => $pw], [], $jarS);
$sl = api('staff_list', 'GET', null, [], [], $jarS);
$mh = curl_multi_init();
$ch = curl_init($base . '/api/company.php?action=staff_update');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_COOKIEFILE => $jarS, CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF-Token: ' . ($sl[1]['csrf'] ?? '')], CURLOPT_POSTFIELDS => json_encode(['ref' => $sub[1]['ref'] ?? 'x', 'status' => 'review'])]);
curl_multi_add_handle($mh, $ch);
curl_multi_exec($mh, $active); usleep(700000); curl_multi_exec($mh, $active);
$t2 = microtime(true);
$sl2 = api('staff_list', 'GET', null, [], [], $jarS);
$tList = microtime(true) - $t2;
do { curl_multi_exec($mh, $active); curl_multi_select($mh, 0.2); } while ($active);
$upd = json_decode((string)curl_multi_getcontent($ch), true);
curl_multi_remove_handle($mh, $ch);
check('الفريق: staff_list بجلسة المعدِّل نفسها لا ينتظر بريد staff_update البطيء', ($sl2[1]['ok'] ?? false) === true && $tList < 2.0 && ($upd['ok'] ?? false) === true, sprintf('%.2fs %s', $tList, json_encode($upd, JSON_UNESCAPED_UNICODE)));
proc_terminate($server3); proc_close($server3); $server3 = null; $base = $keep;

/* (2) ignore_user_abort قبل أول إخراج */
$fn = (string)preg_replace('/^.*?function respondThenContinue/s', '', (string)file_get_contents("$ROOT/api/db.php"));
$fn = substr($fn, 0, (int)strpos($fn, "\n}\n"));
check('respondThenContinue: ignore_user_abort وإغلاق الجلسة قبل echo وflush', ($a = strpos($fn, 'ignore_user_abort(true)')) !== false && ($b = strpos($fn, 'echo $json')) !== false && $a < $b
    && strpos($fn, 'session_write_close') !== false && strpos($fn, 'session_write_close') < $b && strpos($fn, 'flush()') > $b);

/* (4) إعادة المحاولة بعد تشابك أقفال 40001 بعد نقل الملف لا تفقد المرفق */
$trigOk = true;
try {
    $pdo->exec('DROP TRIGGER IF EXISTS tg_company_fault'); $pdo->exec('DROP TABLE IF EXISTS company_fault');
    $pdo->exec('CREATE TABLE company_fault (n INT) ENGINE=MyISAM'); $pdo->exec('INSERT INTO company_fault VALUES (1)');
    $pdo->exec("CREATE TRIGGER tg_company_fault BEFORE INSERT ON company_files FOR EACH ROW BEGIN
        IF (SELECT COUNT(*) FROM company_fault) > 0 THEN DELETE FROM company_fault; SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO = 1213, MESSAGE_TEXT = 'Deadlock found when trying to get lock'; END IF; END");
} catch (Throwable $e) { $trigOk = false; echo "  (تعذّر إنشاء المشغّل: {$e->getMessage()})\n"; }
if ($trigOk) {
    resetRate();
    $r = api('request', 'POST', ['email' => 'dead@example.com', 'phone' => '+966503330002'] + $valid + ['file' => new CURLFile($pdf, 'application/pdf', 'keep.pdf')]);
    $faultLeft = (int)$pdo->query('SELECT COUNT(*) FROM company_fault')->fetchColumn();
    $fr = $r[1]['ok'] ?? false ? $pdo->query("SELECT f.stored_name, f.size FROM company_files f JOIN company_submissions s ON s.id = f.submission_id WHERE s.ref = " . $pdo->quote($r[1]['ref']))->fetchAll() : [];
    $onDisk = $fr && is_file($uploadDirTest . '/' . ($pdo->query("SELECT token FROM company_submissions WHERE ref = " . $pdo->quote($r[1]['ref']))->fetchColumn()) . '/' . $fr[0]['stored_name']);
    check('تشابك أقفال 40001 بعد نقل الملف: تنجح المحاولة الثانية ويبقى المرفق على القرص وفي القاعدة', $faultLeft === 0 && ($r[1]['ok'] ?? false) === true && count($fr) === 1 && $onDisk, $r[2]);
    $dl = $r[1]['ok'] ?? false ? api('download', 'GET', null, ['ref' => $r[1]['ref'], 't' => $r[1]['token'], 'n' => 1]) : [0];
    check('والمرفق يُنزَّل سليمًا بعدها', $dl[0] === 200 && str_starts_with($dl[2], '%PDF'));
    $pdo->exec('DROP TRIGGER IF EXISTS tg_company_fault'); $pdo->exec('DROP TABLE IF EXISTS company_fault');
}

/* (5) تنظيف مفاتيح idem المنتهية بحد 200 صف عند الإدراج وفي cron */
$ins = $pdo->prepare('INSERT INTO company_idem (key_hash, kind, ref, token, created_at) VALUES (?,?,?,?,?)');
$old = gmdate('Y-m-d H:i:s', time() - 30 * 3600);
$pdo->exec('DELETE FROM company_idem');
for ($i = 0; $i < 250; $i++) { $ins->execute([hash('sha256', "old$i"), 'request', 'WSL-R-2020-' . sprintf('%04d', $i), str_repeat('a', 32), $old]); }
for ($i = 0; $i < 5; $i++) { $ins->execute([hash('sha256', "fresh$i"), 'request', 'WSL-R-2026-9' . sprintf('%03d', $i), str_repeat('b', 32), gmdate('Y-m-d H:i:s')]); }
resetRate();
$r = api('request', 'POST', ['email' => 'purge@example.com', 'phone' => '+966503330003', 'idem' => 'purge-' . bin2hex(random_bytes(8))] + $valid);
$expired = (int)$pdo->query("SELECT COUNT(*) FROM company_idem WHERE created_at < '" . gmdate('Y-m-d H:i:s', time() - 24 * 3600) . "'")->fetchColumn();
$fresh = (int)$pdo->query("SELECT COUNT(*) FROM company_idem WHERE created_at >= '" . gmdate('Y-m-d H:i:s', time() - 24 * 3600) . "'")->fetchColumn();
check('تنظيف idem عند الإدراج: يُحذف 200 منتهٍ كحد أقصى ويبقى 50، والحديثة كلها باقية (5 + الجديد)', ($r[1]['ok'] ?? false) === true && $expired === 50 && $fresh === 6, "expired=$expired fresh=$fresh");
$cron = shell_exec('php -d display_errors=0 -d sendmail_path=' . escapeshellarg($sinkScript) . ' ' . escapeshellarg("$RUN/api/cron-company-digest.php") . ' 2>&1');
$expired = (int)$pdo->query("SELECT COUNT(*) FROM company_idem WHERE created_at < '" . gmdate('Y-m-d H:i:s', time() - 24 * 3600) . "'")->fetchColumn();
check('cron-company-digest ينظّف ما بقي من المنتهي', $expired === 0 && (int)$pdo->query('SELECT COUNT(*) FROM company_idem')->fetchColumn() === 6, $cron . " expired=$expired");

/* (6) قاعدة الاسم: ترفض ما يشبه نطاقًا فقط */
$nameCase = function (string $name, int $n) use ($valid) {
    resetRate();
    return api('request', 'POST', ['name' => $name, 'email' => "nm$n@example.com", 'phone' => '+96650444' . sprintf('%04d', $n)] + $valid);
};
foreach (['M.Ali Khan', 'Dr. Ahmed Ali', 'Dr.Ahmed', 'Sara Al-Otaibi', 'نورة العتيبي', 'Mohammed bin Salman'] as $i => $okName) {
    $x = $nameCase($okName, $i);
    check("اسم مقبول: «{$okName}»", ($x[1]['ok'] ?? false) === true, $x[2]);
}
foreach (['example.com', 'visit www.x.sa now', 'a.b.com', 'Ali@mail', 'Ali 2', 'http://x', 'shop.sa'] as $i => $badName) {
    $x = $nameCase($badName, 20 + $i);
    check("اسم مرفوض bad_name: «{$badName}»", $x[0] === 400 && ($x[1]['code'] ?? '') === 'bad_name' && ($x[1]['field'] ?? '') === 'name', $x[2]);
}

/* ---------- بنود المختبر المستقل ---------- */
echo "\nمفتاح إعادة الإرسال idem\n";
resetRate();
$idCount = fn(string $table = 'company_submissions') => (int)$pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
$idemOf = fn() => 'k-' . bin2hex(random_bytes(10));
$k1 = $idemOf();
$rq = ['email' => 'idem1@example.com', 'phone' => '+966501110001'] + $valid;
$n0 = $idCount(); $m0 = count(sinkMails());
$a = api('request', 'POST', ['idem' => $k1] + $rq);
$aMails = mailsTo('idem1@example.com', $a[1]['ref'] ?? 'x', 1);
$b = api('request', 'POST', ['idem' => $k1] + $rq);
usleep(600000);
check('idem: الطلب الأول ينجح', $a[0] === 200 && $a[1]['ok'] === true && $idCount() === $n0 + 1, $a[2]);
check('idem: إعادة الإرسال تعيد المرجع والرمز نفسيهما', $b[0] === 200 && $b[1]['ok'] === true && $b[1]['ref'] === $a[1]['ref'] && $b[1]['token'] === $a[1]['token'], $b[2]);
check('idem: لا صف جديد ولا بريد ثانٍ للزائر', $idCount() === $n0 + 1 && count(mailsTo('idem1@example.com', $a[1]['ref'])) === 1 && count($aMails) === 1);
check('idem: رد الإعادة JSON نظيف', pureJson($b));
$a2 = api('request', 'POST', ['idem' => $idemOf(), 'email' => 'idem2@example.com', 'phone' => '+966501110002'] + $valid);
$a3 = api('request', 'POST', ['idem' => $idemOf(), 'email' => 'idem3@example.com', 'phone' => '+966501110003'] + $valid);
check('idem: مفتاحان مختلفان ينشئان معاملتين مختلفتين', $a2[1]['ok'] && $a3[1]['ok'] && $a2[1]['ref'] !== $a3[1]['ref'] && $a2[1]['ref'] !== $a[1]['ref'] && $idCount() === $n0 + 3, $a2[2] . $a3[2]);
$c = api('contact', 'POST', ['idem' => $k1, 'email' => 'idem1@example.com'] + $contact);
check('idem: المفتاح نفسه لنوع آخر لا يتصادم (contact جديد)', $c[1]['ok'] === true && str_starts_with($c[1]['ref'], 'WSL-C-') && $idCount() === $n0 + 4, $c[2]);
$cc = api('contact', 'POST', ['idem' => $k1, 'email' => 'idem1@example.com'] + $contact);
check('idem: وإعادة contact بالمفتاح تعيد المعاملة نفسها', $cc[1]['ref'] === $c[1]['ref'] && $idCount() === $n0 + 4);
foreach (['قصير', 'short-key', str_repeat('a', 65), 'has space in the key 123456', 'مفتاح-عربي-طويل-جدا-جدا-1234', "bad\nkey-0123456789abcdef"] as $badKey) {
    $x = api('request', 'POST', ['idem' => $badKey] + $rq);
    check('idem غير صالح مرفوض 400 bad_idem: ' . json_encode($badKey, JSON_UNESCAPED_UNICODE), $x[0] === 400 && $x[1]['code'] === 'bad_idem' && ($x[1]['field'] ?? '') === 'idem' && $idCount() === $n0 + 4, $x[2]);
}
$x = api('request', 'POST', ['idem' => 'short', 'lang' => 'en'] + $rq);
check('idem غير صالح: الرسالة بلغة الطلب', $x[1]['code'] === 'bad_idem' && !preg_match('/\p{Arabic}/u', $x[1]['error']), $x[2]);
$x = api('request', 'POST', ['idem' => str_repeat('A', 16)] + ['email' => 'idem4@example.com', 'phone' => '+966501110004'] + $valid);
$x2 = api('request', 'POST', ['idem' => str_repeat('b', 64)] + ['email' => 'idem5@example.com', 'phone' => '+966501110005'] + $valid);
check('idem: حدّا الطول 16 و64 مقبولان', $x[1]['ok'] === true && $x2[1]['ok'] === true, $x[2] . $x2[2]);
$cols = $pdo->query('SHOW COLUMNS FROM company_idem')->fetchAll(PDO::FETCH_COLUMN);
check('جدول company_idem بلا بيانات شخصية: مفتاح مجزّأ ومرجع ورمز فقط', $cols === ['key_hash', 'kind', 'ref', 'token', 'created_at']
    && (int)$pdo->query("SELECT COUNT(*) FROM company_idem WHERE key_hash = " . $pdo->quote($k1) . " OR ref = ''")->fetchColumn() === 0
    && (int)$pdo->query("SELECT COUNT(*) FROM company_idem WHERE key_hash = " . $pdo->quote(hash('sha256', 'request:' . $k1)))->fetchColumn() === 1);
/* انتهاء الصلاحية بعد 24 ساعة */
$pdo->prepare('UPDATE company_idem SET created_at = ? WHERE key_hash = ?')->execute([gmdate('Y-m-d H:i:s', time() - 25 * 3600), hash('sha256', 'request:' . $k1)]);
resetRate();
$n1 = $idCount();
$e = api('request', 'POST', ['idem' => $k1, 'email' => 'idem6@example.com', 'phone' => '+966501110006'] + $valid);
check('idem: بعد 24 ساعة يُعامل الطلب كجديد', $e[1]['ok'] === true && $e[1]['ref'] !== $a[1]['ref'] && $idCount() === $n1 + 1, $e[2]);
$e2 = api('request', 'POST', ['idem' => $k1, 'email' => 'idem6@example.com', 'phone' => '+966501110006'] + $valid);
check('idem: والمفتاح المجدَّد يعمل من جديد', $e2[1]['ref'] === $e[1]['ref'] && $idCount() === $n1 + 1, $e2[2]);

/* ضياع الرد في الاستشارة: الإعادة لا تعطي slot_taken ولا حجزًا ثانيًا */
resetRate();
$kd = dayOn([0, 1, 2, 3, 4], 21); $kk = $idemOf();
$cons = ['email' => 'idemk@example.com', 'phone' => '+966501110010', 'date' => $kd, 'time' => 780, 'dur' => 'm', 'idem' => $kk] + $consult;
$k0 = (int)$pdo->query("SELECT COUNT(*) FROM company_submissions WHERE kind='consult'")->fetchColumn();
$k1r = api('consult', 'POST', $cons);
mailsTo('idemk@example.com', $k1r[1]['ref'] ?? 'x', 1);
$k2r = api('consult', 'POST', $cons);
usleep(600000);
check('idem استشارة: الإعادة تعيد الحجز نفسه لا slot_taken', $k1r[1]['ok'] === true && $k2r[0] === 200 && $k2r[1]['ok'] === true && $k2r[1]['ref'] === $k1r[1]['ref'] && $k2r[1]['token'] === $k1r[1]['token'], $k2r[2]);
check('idem استشارة: حجز واحد وبريد واحد', (int)$pdo->query("SELECT COUNT(*) FROM company_submissions WHERE kind='consult'")->fetchColumn() === $k0 + 1 && count(mailsTo('idemk@example.com', $k1r[1]['ref'])) === 1);
$other = api('consult', 'POST', ['idem' => $idemOf(), 'email' => 'idemk2@example.com', 'phone' => '+966501110011'] + $cons);
check('idem استشارة: مفتاح آخر على الموعد نفسه يبقى slot_taken', $other[0] === 409 && $other[1]['code'] === 'slot_taken', $other[2]);

/* التزامن: ثماني طلبات متزامنة بمفتاح واحد */
foreach ([['request', 'idemc1@example.com', null], ['consult', 'idemc2@example.com', 840]] as [$kind, $mail, $tm]) {
    resetRate();
    $ck = $idemOf(); $body = ['idem' => $ck, 'email' => $mail, 'phone' => '+966501110020'] + ($kind === 'consult' ? ['date' => $kd, 'time' => $tm, 'dur' => 's'] + $consult : $valid);
    $tbl = "SELECT COUNT(*) FROM company_submissions WHERE email = " . $pdo->quote($mail);
    $mh = curl_multi_init(); $hs = [];
    for ($i = 0; $i < 8; $i++) {
        $ch = curl_init($base . '/api/company.php?action=' . $kind);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($body)]);
        curl_multi_add_handle($mh, $ch); $hs[] = $ch;
    }
    do { curl_multi_exec($mh, $active); curl_multi_select($mh, 0.2); } while ($active);
    $refs = []; $bad = [];
    foreach ($hs as $ch) { $j = json_decode((string)curl_multi_getcontent($ch), true); if (($j['ok'] ?? false) === true) { $refs[$j['ref'] . '|' . $j['token']] = 1; } else { $bad[] = $j; } curl_multi_remove_handle($mh, $ch); }
    check("idem متزامن ($kind): الثمانية ok بمرجع ورمز واحد", count($refs) === 1 && !$bad, json_encode($bad, JSON_UNESCAPED_UNICODE));
    check("idem متزامن ($kind): صف واحد فقط في القاعدة وبريد واحد للزائر", (int)$pdo->query($tbl)->fetchColumn() === 1 && count(mailsTo($mail, explode('|', (string)array_key_first($refs))[0], 1)) === 1);
}

echo "\nتوقيت الرياض والتواريخ والتسميات في البريد والشاشة\n";
$ld = dayOn([0, 1, 2, 3, 4], 27);
resetRate();
$lr = api('consult', 'POST', ['email' => 'long@example.com', 'phone' => '+966501110030', 'date' => $ld, 'time' => 930, 'dur' => 'm', 'topic' => 'dev'] + $consult);
$lm = mailsTo('long@example.com', $lr[1]['ref'] ?? 'x', 1);
check('بريد الاستشارة (عربي): اليوم والشهر مكتوبان والوقت بتوقيت الرياض', count($lm) === 1 && str_contains($lm[0]['body'], longDate($ld, 'ar')) && str_contains($lm[0]['body'], '15:30') && !str_contains($lm[0]['body'], $ld), $lm[0]['body'] ?? '');
check('المثال المرجعي: 2026-12-27 هو «الأحد 27 ديسمبر 2026» و"Sunday, 27 December 2026"', longDate('2026-12-27', 'ar') === 'الأحد 27 ديسمبر 2026' && longDate('2026-12-27', 'en') === 'Sunday, 27 December 2026' && companyDateLong('2026-12-27', 'ar') === 'الأحد 27 ديسمبر 2026' && companyDateLong('2026-12-27', 'en') === 'Sunday, 27 December 2026');
check('كل الأيام والأشهر تطابق الجدول المستقل (365 يومًا)', (function () {
    for ($i = 0; $i < 365; $i++) { $d = gmdate('Y-m-d', strtotime("2026-01-01 +$i days")); foreach (['ar', 'en'] as $lg) { if (companyDateLong($d, $lg) !== longDate($d, $lg)) { return false; } } }
    return true;
})());
$lt = mailsTo('team@example.test', $lr[1]['ref'] ?? 'x', 1);
check('بريد الفريق: موضوع الاستشارة بتسمية العميل «تطوير منتج رقمي»', count($lt) === 1 && str_contains($lt[0]['body'], 'تطوير منتج رقمي') && !str_contains($lt[0]['body'], 'تطوير البرمجيات'), $lt[0]['body'] ?? '');
resetRate();
$le = api('consult', 'POST', ['email' => 'longen@example.com', 'phone' => '+966501110031', 'date' => $ld, 'time' => 990, 'dur' => 's', 'topic' => 'dev', 'lang' => 'en', 'name' => 'Khalid Alharbi', 'note' => 'We want to assess our digital readiness.'] + $consult);
$lem = mailsTo('longen@example.com', $le[1]['ref'] ?? 'x', 1);
check('بريد الاستشارة (إنجليزي): اليوم والشهر بالإنجليزية وبلا حرف عربي', count($lem) === 1 && str_contains($lem[0]['body'], longDate($ld, 'en')) && str_contains($lem[0]['body'], '16:30') && !preg_match('/\p{Arabic}/u', $lem[0]['subject'] . $lem[0]['body']), $lem[0]['body'] ?? '');
resetRate();
$sv = api('request', 'POST', ['email' => 'svc@example.com', 'phone' => '+966501110032', 'service' => 'con'] + $valid);
$svt = mailsTo('team@example.test', $sv[1]['ref'] ?? 'x', 1);
check('بريد الفريق: الخدمة بتسمية العميل «الاستشارات في التحول الرقمي»', count($svt) === 1 && str_contains($svt[0]['body'], 'الاستشارات في التحول الرقمي'), $svt[0]['body'] ?? '');
/* مطابقة التسميات لواجهة العميل forms-i18n.js حرفيًا */
$i18n = (string)file_get_contents("$ROOT/homepage/assets/forms-i18n.js");
$labelsOk = true; $why = '';
$jsAll = [];
preg_match_all('/\b(services|topics|types|countries): \{([^}]*)\}/u', $i18n, $blocks, PREG_SET_ORDER);
foreach ($blocks as $i => $bl) {   // أول ثلاث كتل عربية ثم ثلاث إنجليزية، حسب ترتيب الملف
    preg_match_all("/(\w+): '([^']*)'/u", $bl[2], $pairs, PREG_SET_ORDER);
    foreach ($pairs as $pr) { $jsAll[(preg_match('/\p{Arabic}/u', $bl[2]) ? 'ar' : 'en')][['services' => 'service', 'topics' => 'topic', 'types' => 'type', 'countries' => 'country'][$bl[1]]][$pr[1]] = $pr[2]; }
}
$n = 0;
foreach ($jsAll as $lg => $groups) { foreach ($groups as $g => $vals) { foreach ($vals as $k => $v) { $n++; if (companyLabel($g, $k, $lg) !== $v) { $labelsOk = false; $why .= "$lg.$g.$k: " . companyLabel($g, $k, $lg) . " != $v; "; } } } }
check("تسميات الخدمة والموضوع ونوع الرسالة في الواجهة والبريد مطابقة لنماذج العميل ($n تسمية)", $labelsOk && $n >= 44, $why . $n);
$staffHtml = (string)file_get_contents("$ROOT/staff-requests.html");
$staffOk = true; $why = '';
foreach ($jsAll as $lg => $groups) {
    foreach (['service' => 'svc', 'topic' => 'tp', 'type' => 'ty', 'country' => 'co'] as $g => $stKey) {
        foreach ($groups[$g] as $k => $v) { if (!str_contains($staffHtml, "$k: '$v'")) { $staffOk = false; $why .= "$lg.$g.$k; "; } }
    }
}
check('شاشة الفريق: التسميات نفسها حرفيًا (عربي وإنجليزي)', $staffOk, $why);
check('شاشة الفريق: لا تسمية قديمة «تطوير البرمجيات»', !str_contains($staffHtml, 'تطوير البرمجيات') && !str_contains($staffHtml, "'Software development'"));
check('شاشة الفريق: كل toLocaleString بتوقيت Asia/Riyadh', substr_count($staffHtml, 'toLocale') >= 1 && substr_count($staffHtml, 'toLocale') === substr_count($staffHtml, "timeZone: 'Asia/Riyadh'"));
check('شاشة الفريق: لا dd بدفع اتجاه ltr كامل، والقيم اللاتينية داخل bdi dir=ltr والفاصلة العربية', !str_contains($staffHtml, 'dd.ltr') && str_contains($staffHtml, "el('bdi'") && str_contains($staffHtml, "comma: '،'") && str_contains($staffHtml, "comma: ','") && str_contains($staffHtml, 'function slotLine'));
check('شاشة الفريق: لا فاصلة لاتينية ثابتة في سطر الموعد', !str_contains($staffHtml, "t('minutes') + ', '"));
/* رسالة نوع الملف بتسمية الواجهة */
resetRate();
$bad = mkTmp('note.txt', "plain text, not an allowed type");
$ft = api('request', 'POST', $fields + ['file' => new CURLFile($bad, 'text/plain', 'note.txt')]);
$fte = api('request', 'POST', ['lang' => 'en'] + $fields + ['file' => new CURLFile($bad, 'text/plain', 'note.txt')]);
$names = ['PDF', 'DOC', 'DOCX', 'PNG', 'JPG', 'WebP'];
$hasAll = fn(string $t) => count(array_filter($names, fn($n) => str_contains($t, $n))) === 6 && !str_contains($t, 'WEBP') && !str_contains($t, 'Word');
check('رسالة نوع الملف (عربي): PDF وDOC وDOCX وPNG وJPG وWebP', $ft[0] === 415 && $ft[1]['code'] === 'file_type' && $hasAll($ft[1]['error']), $ft[2]);
check('رسالة نوع الملف (إنجليزي) بلا حرف عربي', $fte[0] === 415 && $hasAll($fte[1]['error']) && !preg_match('/\p{Arabic}/u', $fte[1]['error']), $fte[2]);

/* ---------- فشل البريد لا يُفشل المعاملة ---------- */
echo "\nفشل البريد\n";
$errLog = sys_get_temp_dir() . '/company-errlog-' . getmypid() . '.txt';
@unlink($errLog);
$port2 = $port + 1;
$server2 = proc_open(['php', '-d', 'sendmail_path=/bin/false', '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' . $errLog, '-d', 'post_max_size=40M', '-S', "127.0.0.1:$port2", '-t', $RUN],
    [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p2, $RUN, ['PATH' => getenv('PATH')]);
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $port2)) { break; } usleep(100000); }
$keep = $base; $base = "http://127.0.0.1:$port2";
resetRate();
$r = api('request', 'POST', $valid);
$st2 = api('staff_list', 'GET', null, [], [], $jar);
$base = $keep;
$logText = (string)@file_get_contents($errLog);
check('sendmail معطّل: الطلب ينجح ويُعاد المرجع', $r[0] === 200 && $r[1]['ok'] === true && preg_match('/^WSL-R-/', $r[1]['ref']), $r[2]);
check('العطل مسجَّل بالمرجع فقط', str_contains($logText, 'WESAL_COMPANY_MAIL_FAIL: ' . ($r[1]['ref'] ?? '?')));
check('سجل الأخطاء بلا بريد ولا جوال ولا اسم', !preg_match('/example\.com|example\.test|\+9665|سارة/u', $logText), $logText);
@unlink($errLog);

/* ---------- النظافة ---------- */
echo "\nالملفات\n";
foreach (glob("$ROOT/api/company*.php") as $f) {
    check('يبدأ بـ <?php بلا بايت قبلها: ' . basename($f), file_get_contents($f, false, null, 0, 5) === '<?php');
}
$direct = shell_exec('php ' . escapeshellarg("$ROOT/api/company-lib.php") . ' 2>&1');
check('فتح company-lib.php مباشرة لا يعرض شيئًا', trim((string)$direct) === '');

echo "\n" . ($fails ? "✗ فشل $fails من $total\n" : "✓ نجحت كل الفحوص ($total)\n");
exit($fails ? 1 : 0);
