<?php
/* مرفقات طلبات محفل: فحص الامتداد والنوع الفعلي والحجم، حفظ بأسماء عشوائية خارج الجذر العام إن أمكن،
   وتنزيل لا يُقدَّم فيه الملف مباشرة أبداً. */
if (!defined('MAHFAL_API')) { http_response_code(404); exit; }

/* النوع الفعلي يُقرأ بـ finfo من محتوى الملف لا من ترويسة المتصفح. ملفات Office القديمة تُكتشف
   أحياناً بأنواع حاوية عامة، وملفات OOXML بنوع zip، فتُقبل مع الامتداد الموافق لها فقط. */
const MAHFAL_FILE_TYPES = [
    'pdf'  => ['application/pdf'],
    'png'  => ['image/png'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'webp' => ['image/webp'],
    'doc'  => ['application/msword', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2', 'application/CDFV2-corrupt'],
    'xls'  => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2', 'application/CDFV2-corrupt', 'application/msword'],
    'ppt'  => ['application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2', 'application/CDFV2-corrupt', 'application/msword'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/x-zip-compressed'],
    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/x-zip-compressed'],
    'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/x-zip-compressed'],
];
/* النوع المُرسَل عند التنزيل يتبع الامتداد المسموح لا ما اكتشفه finfo من حاويات عامة */
const MAHFAL_DOWNLOAD_MIME = [
    'pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp',
    'doc' => 'application/msword', 'xls' => 'application/vnd.ms-excel', 'ppt' => 'application/vnd.ms-powerpoint',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
];

/** مجلد الرفع: MAHFAL_UPLOAD_DIR، ثم STORAGE_DIR/mahfal-uploads، ثم مجلد النظام المؤقت. يُحمى بـ .htaccess */
function mfUploadRoot(): string
{
    if (defined('MAHFAL_UPLOAD_DIR')) { $dir = MAHFAL_UPLOAD_DIR; }
    elseif (defined('STORAGE_DIR')) { $dir = rtrim(STORAGE_DIR, '/') . '/mahfal-uploads'; }
    else { $dir = sys_get_temp_dir() . '/mahfal-uploads'; }
    if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
    $guard = $dir . '/.htaccess';
    if (is_dir($dir) && !is_file($guard)) {
        @file_put_contents($guard, "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    return $dir;
}

function mfRequestDir(string $token): string
{
    return mfUploadRoot() . '/' . $token;
}

/** اسم العرض: بلا مسار ولا حروف تحكم ولا علامات تخرّب الترويسة، بطول محدود وامتداده محفوظ */
function mfDisplayName(string $name, string $ext): string
{
    $base = preg_replace('#^.*[\\\\/]#u', '', $name);
    $base = preg_replace('/[\x00-\x1F\x7F"<>:*?|\\\\\/]+/u', '_', strip_tags((string)$base));
    $base = trim(preg_replace('/\.{2,}/', '.', (string)$base), " .\t");
    $stem = pathinfo($base, PATHINFO_FILENAME);
    $stem = mb_substr(trim($stem), 0, 100) ?: 'file';
    return $stem . '.' . $ext;
}

/** ملفات $_FILES بصيغة موحدة: قائمة عناصر name/tmp/error/size، سواء جاءت files أو files[] أو file */
function mfRawUploads(): array
{
    $list = [];
    foreach (['files', 'file'] as $field) {
        $f = $_FILES[$field] ?? null;
        if (!$f) { continue; }
        foreach (is_array($f['name']) ? array_keys($f['name']) : [null] as $i) {
            $pick = fn($k) => $i === null ? $f[$k] : $f[$k][$i];
            $list[] = ['name' => (string)$pick('name'), 'tmp' => (string)$pick('tmp_name'), 'error' => (int)$pick('error')];
        }
    }
    return array_values(array_filter($list, fn($u) => $u['error'] !== UPLOAD_ERR_NO_FILE && $u['name'] !== ''));
}

/** يفحص ملفاً واحداً ويعيد وصفه أو يوقف الطلب بالخطأ المناسب */
function mfInspectUpload(array $u): array
{
    if (in_array($u['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) { mfFail('file_size', 413, 'files'); }
    if ($u['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($u['tmp'])) { mfFail('file_upload', 400, 'files'); }
    $size = (int)filesize($u['tmp']);
    if ($size <= 0) { mfFail('file_upload', 400, 'files'); }
    if ($size > MAHFAL_MAX_FILE_BYTES) { mfFail('file_size', 413, 'files'); }
    $ext = strtolower(pathinfo($u['name'], PATHINFO_EXTENSION));
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($u['tmp']);
    if (!isset(MAHFAL_FILE_TYPES[$ext]) || !in_array($mime, MAHFAL_FILE_TYPES[$ext], true)) { mfFail('file_type', 415, 'files'); }
    return ['tmp' => $u['tmp'], 'name' => mfDisplayName($u['name'], $ext), 'ext' => $ext, 'mime' => $mime, 'size' => $size];
}

/** كل الملفات الجديدة بعد الفحص. $slots عدد الأماكن الفارغة (5 ناقص ما يبقى من القديمة) */
function mfCollectUploads(int $slots): array
{
    $raw = mfRawUploads();
    if (count($raw) > max(0, $slots)) { mfFail('files_count', 400, 'files'); }
    return array_map('mfInspectUpload', $raw);
}

/** ينقل الملفات إلى مجلد الطلب باسم عشوائي. عند أي فشل يحذف ما نُقل ويرمي استثناءً يعالجه المستدعي */
function mfStoreUploads(string $token, array $uploads): array
{
    $dir = mfRequestDir($token);
    if ($uploads && !is_dir($dir) && !@mkdir($dir, 0750, true)) { throw new RuntimeException('MAHFAL_UPLOAD_DIR'); }
    $stored = [];
    foreach ($uploads as $u) {
        $name = bin2hex(random_bytes(16)) . '.bin';
        if (!@move_uploaded_file($u['tmp'], $dir . '/' . $name)) {
            mfDeleteStored($token, array_column($stored, 'stored_name'));
            throw new RuntimeException('MAHFAL_UPLOAD_MOVE');
        }
        @chmod($dir . '/' . $name, 0640);
        $stored[] = ['orig_name' => $u['name'], 'stored_name' => $name, 'mime' => $u['mime'], 'size' => $u['size']];
    }
    return $stored;
}

function mfDeleteStored(string $token, array $storedNames): void
{
    foreach ($storedNames as $name) {
        if (preg_match('/^[a-f0-9]{32}\.bin$/', (string)$name)) { @unlink(mfRequestDir($token) . '/' . $name); }
    }
    @rmdir(mfRequestDir($token));   // ينجح فقط إن فرغ المجلد
}

/** يرسل الملف للتنزيل فقط. لا يُعرض داخل الصفحة ولا يُخمَّن نوعه */
function mfStreamFile(string $token, array $file): void
{
    $path = mfRequestDir($token) . '/' . $file['stored_name'];
    if (!preg_match('/^[a-f0-9]{32}\.bin$/', $file['stored_name']) || !is_file($path)) { mfFail('not_found', 404); }
    $ext = strtolower(pathinfo($file['orig_name'], PATHINFO_EXTENSION));
    $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $file['orig_name']);
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: ' . (MAHFAL_DOWNLOAD_MIME[$ext] ?? 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($file['orig_name']));
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}
