<?php
/* نواة محفل: الثوابت والنصوص والردود والجداول والمعدّلات. لا منطق تسعير ولا بريد هنا. */
if (!defined('MAHFAL_API')) { http_response_code(404); exit; }

const MAHFAL_MAX_FILES       = 5;
const MAHFAL_MAX_FILE_BYTES  = 5242880;
const MAHFAL_MAX_JSON_BYTES  = 65536;
const MAHFAL_MAX_BODY_BYTES  = 27262976;   // خمسة ملفات بحجمها الأقصى وهامش للحقول
const MAHFAL_QUOTE_DAYS      = 30;
const MAHFAL_CREATE_PER_HOUR = 6;
const MAHFAL_BAD_TOKEN_HOUR  = 30;
const MAHFAL_BUSY_PER_MINUTE = 30;
const MAHFAL_DECLINE_REASONS = ['price_high', 'scope', 'timing', 'other_vendor', 'postponed', 'other'];
const MAHFAL_EDITABLE        = ['received', 'quoted'];

if (!defined('MAHFAL_BASE_URL')) { define('MAHFAL_BASE_URL', 'https://mahfal.wesalinnovation.sa'); }

/** اللغة الحالية للردود: تُضبط مرة من الطلب ثم تُقرأ حيث يلزم */
function mfLang(?string $set = null): string
{
    static $lang = 'ar';
    if ($set !== null) { $lang = $set === 'en' ? 'en' : 'ar'; }
    return $lang;
}

function mfText(string $key, array $vars = [], ?string $lang = null): string
{
    $text = MAHFAL_STRINGS[$lang ?? mfLang()][$key] ?? $key;
    $map = [];
    foreach ($vars as $k => $v) { $map['{' . $k . '}'] = (string)$v; }
    return $map ? strtr($text, $map) : $text;
}

/** رد خطأ بصيغة db.php مع مفتاح آلي code واسم الحقل عند الحاجة، ليلوّن الواجهة الحقل */
function mfFail(string $code, int $status = 400, ?string $field = null, array $vars = []): void
{
    $body = ['ok' => false, 'error' => mfText('err.' . $code, $vars), 'code' => $code];
    if ($field !== null) { $body['field'] = $field; }
    out($body, $status);
}

/** وقت UTC بصيغة MySQL. كل أوقات محفل المخزّنة UTC وتُعرض بصيغة ISO 8601 */
function mfNow(): string { return gmdate('Y-m-d H:i:s'); }

function mfIso(?string $utc): ?string
{
    return $utc ? str_replace(' ', 'T', $utc) . 'Z' : null;
}

function mfLinks(string $token, string $lang = 'ar'): array
{
    $base = rtrim(MAHFAL_BASE_URL, '/') . ($lang === 'en' ? '/en' : '');
    return ['view' => $base . '/r/?t=' . $token, 'quote' => $base . '/q/?t=' . $token];
}

function mfRef(int $id): string { return sprintf('MF-%s-%05d', gmdate('Y'), $id); }

/** يزيل ما يكسر ترويسات البريد: أسطراً جديدة وحروف تحكم */
function mfHeaderSafe(string $s): string
{
    return trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s));
}

function mfJsonDecode(?string $json): array
{
    $v = $json === null || $json === '' ? null : json_decode($json, true);
    return is_array($v) ? $v : [];
}

function mfJsonEncode(array $v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/* ---------- الإدخال ---------- */

/** يحمي من أجسام ضخمة قبل قراءتها. إن تجاوز الطلب post_max_size يفرغ PHP الحقول فنكشفه هنا */
function mfGuardBodySize(): void
{
    $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    $multipart = stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') === 0;
    if ($len > ($multipart ? MAHFAL_MAX_BODY_BYTES : MAHFAL_MAX_JSON_BYTES)) { mfFail('too_large', 413); }
    if ($multipart && $len > 0 && !$_POST && !$_FILES) { mfFail('too_large', 413); }
}

/** حقول النموذج: multipart أو JSON. المعامل الأول في الرابط يخدم تنزيل الملف بالمتصفح */
function mfInput(): array
{
    $in = $_POST ?: body();
    foreach (['action', 'token', 'lang', 'file_id', 'id'] as $k) {
        if (!isset($in[$k]) && isset($_GET[$k])) { $in[$k] = $_GET[$k]; }
    }
    if (!isset($in['token']) && isset($_GET['t'])) { $in['token'] = $_GET['t']; }
    return $in;
}

/** عدّاد بنافذة ساعة أو دقيقة لكل IP. الرسالة محلية بخلاف rateLimit() التي تردّ بالعربية دائماً */
function mfRate(string $bucket, int $max, bool $hourly): bool
{
    $window = $hourly ? date('Y-m-d H:00:00') : windowMinute();
    return hitCounter(($hourly ? 'h:' : 'm:') . $bucket, clientIp(), $window) <= $max;
}

/* ---------- الجداول ---------- */

const MAHFAL_SCHEMA = [
    "CREATE TABLE IF NOT EXISTS mahfal_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ref VARCHAR(20) NOT NULL,
        token CHAR(32) NOT NULL,
        mode ENUM('package','custom') NOT NULL,
        pack VARCHAR(10) NOT NULL,
        items JSON NULL,
        params JSON NULL,
        requester_type ENUM('self','entity') NOT NULL,
        name VARCHAR(100) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        email VARCHAR(120) NOT NULL,
        entity_ar VARCHAR(120) NULL,
        entity_en VARCHAR(120) NULL,
        entity_city VARCHAR(60) NULL,
        entity_region VARCHAR(60) NULL,
        event_ar VARCHAR(150) NOT NULL,
        event_en VARCHAR(150) NULL,
        event_city VARCHAR(60) NOT NULL,
        event_region VARCHAR(60) NOT NULL,
        description TEXT NULL,
        lang ENUM('ar','en') NOT NULL DEFAULT 'ar',
        status ENUM('received','quoted','approved','declined') NOT NULL DEFAULT 'received',
        quote JSON NULL,
        decision_reason VARCHAR(20) NULL,
        decision_note VARCHAR(1000) NULL,
        decided_at DATETIME NULL,
        ip VARCHAR(45) NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_mahfal_ref (ref),
        UNIQUE KEY uq_mahfal_token (token),
        KEY ix_mahfal_status (status),
        KEY ix_mahfal_email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS mahfal_files (
        id INT AUTO_INCREMENT PRIMARY KEY,
        request_id INT NOT NULL,
        orig_name VARCHAR(160) NOT NULL,
        stored_name VARCHAR(80) NOT NULL,
        mime VARCHAR(100) NOT NULL,
        size INT UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL,
        KEY ix_mahfal_files_request (request_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];

/** عروض النموذج القديم (أسطرها بلا حقل extra) لا تُعرض: يعود طلبها إلى «تم الاستلام» ليُسعَّر من جديد عند أول تعديل */
function mahfalDropLegacyQuotes(): void
{
    db()->exec("UPDATE mahfal_requests SET quote=NULL, status='received' WHERE status='quoted' AND quote NOT LIKE '%\"extra\"%'");
}

/** يُستدعى مع كل طلب وهو آمن للتكرار. نسخته الحرفية في schema.sql للسجل */
function mahfalEnsureSchema(): void
{
    static $done = false;
    if ($done) { return; }
    $done = true;
    foreach (MAHFAL_SCHEMA as $sql) { db()->exec($sql); }
    mahfalDropLegacyQuotes();
}
