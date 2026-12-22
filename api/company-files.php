<?php
/* مرفقات طلبات الشركة: فحص الامتداد والنوع الفعلي والحجم، حفظ بأسماء عشوائية خارج الجذر العام إن أمكن،
   وتنزيل لا يُعرض فيه الملف داخل الصفحة أبداً. */
if (!defined('COMPANY_API')) { http_response_code(404); exit; }

/* النوع الفعلي يُقرأ بـ finfo من المحتوى لا من ترويسة المتصفح. ملفات OOXML تُكتشف بنوع zip وتُفحص حاويتها أيضاً */
const COMPANY_FILE_TYPES = [
    'pdf'  => ['application/pdf'],
    'png'  => ['image/png'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'webp' => ['image/webp'],
    'doc'  => ['application/msword', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2', 'application/CDFV2-corrupt'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/x-zip-compressed'],
];
const COMPANY_DOWNLOAD_MIME = [
    'pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
];

/** مسار المرفقات بلا آثار جانبية: COMPANY_UPLOAD_DIR، ثم STORAGE_DIR/company-uploads، ثم storage/company-uploads في جذر المشروع */
function companyUploadDir(): string
{
    if (defined('COMPANY_UPLOAD_DIR')) { return COMPANY_UPLOAD_DIR; }
    if (defined('STORAGE_DIR')) { return rtrim(STORAGE_DIR, '/') . '/company-uploads'; }
    return dirname(__DIR__) . '/storage/company-uploads';
}

/** ينشئ المجلد ويحميه بـ .htaccess. إن تعذّرت الكتابة يرمي خطأً واضحاً (503 storage) لا عطلاً مبهماً */
function companyUploadRoot(): string
{
    $dir = companyUploadDir();
    if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
    $guard = $dir . '/.htaccess';
    if (is_dir($dir) && !is_file($guard)) {
        @file_put_contents($guard, "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        error_log('WESAL_COMPANY_STORAGE: مجلد المرفقات غير قابل للكتابة');
        throw new CompanyError('storage', 500, 'file');   // لا 503: LiteSpeed قد يستبدل جسمه بصفحة HTML فتضيع رسالة JSON
    }
    return $dir;
}

function companyRequestDir(string $token): string { return companyUploadDir() . '/' . $token; }

/** اسم العرض: بلا مسار ولا حروف تحكم ولا علامات تخرّب الترويسة، بطول محدود وامتداده محفوظ */
function companyDisplayName(string $name, string $ext): string
{
    $base = preg_replace('#^.*[\\\\/]#u', '', $name) ?? '';
    $base = preg_replace('/[\x00-\x1F\x7F"<>:*?|\\\\\/]+/u', '_', strip_tags($base)) ?? '';
    $base = trim(preg_replace('/\.{2,}/', '.', $base) ?? '', " .\t");
    $stem = mb_substr(trim(pathinfo($base, PATHINFO_FILENAME)), 0, 100) ?: 'file';
    return $stem . '.' . $ext;
}

/** ملفات $_FILES لحقل واحد بصيغة موحدة، سواء جاء name أو name[] */
function companyRawUploads(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f) { return []; }
    $list = [];
    foreach (is_array($f['name']) ? array_keys($f['name']) : [null] as $i) {
        $pick = fn($k) => $i === null ? $f[$k] : $f[$k][$i];
        $list[] = ['name' => (string)$pick('name'), 'tmp' => (string)$pick('tmp_name'), 'error' => (int)$pick('error')];
    }
    return array_values(array_filter($list, fn($u) => $u['error'] !== UPLOAD_ERR_NO_FILE && $u['name'] !== ''));
}

function companyInspectUpload(array $u): array
{
    if (in_array($u['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) { throw new CompanyError('file_size', 413, 'file'); }
    if ($u['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($u['tmp'])) { throw new CompanyError('file_upload', 400, 'file'); }
    $size = (int)filesize($u['tmp']);
    if ($size <= 0) { throw new CompanyError('file_upload', 400, 'file'); }
    if ($size > COMPANY_MAX_FILE_BYTES) { throw new CompanyError('file_size', 413, 'file'); }
    $ext = strtolower(pathinfo($u['name'], PATHINFO_EXTENSION));
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($u['tmp']);
    if (!isset(COMPANY_FILE_TYPES[$ext]) || !in_array($mime, COMPANY_FILE_TYPES[$ext], true)) { throw new CompanyError('file_type', 415, 'file'); }
    if ($ext === 'docx' && class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        $ok = $zip->open($u['tmp']) === true && $zip->locateName('word/document.xml') !== false;
        @$zip->close();
        if (!$ok) { throw new CompanyError('file_type', 415, 'file'); }
    }
    return ['tmp' => $u['tmp'], 'name' => companyDisplayName($u['name'], $ext), 'ext' => $ext, 'mime' => $mime, 'size' => $size];
}

/** ملفات الطلب بعد الفحص. العدد الزائد يوقف الطلب قبل فحص أي ملف */
function companyCollectUploads(string $kind): array
{
    $field = COMPANY_FILE_FIELD[$kind] ?? null;
    if ($field === null) { return []; }
    $raw = companyRawUploads($field);
    if (count($raw) > min(COMPANY_FILE_LIMIT[$kind], COMPANY_MAX_FILES)) { throw new CompanyError('files_count', 400, 'file'); }
    return array_map('companyInspectUpload', $raw);
}

/** ينقل الملفات إلى مجلد الطلب باسم عشوائي. عند الفشل يحذف ما نُقل ويرمي استثناءً */
function companyStoreUploads(string $token, array $uploads): array
{
    if ($uploads) { companyUploadRoot(); }
    $dir = companyRequestDir($token);
    if ($uploads && !is_dir($dir) && !@mkdir($dir, 0750, true)) { throw new RuntimeException('COMPANY_UPLOAD_DIR'); }
    $stored = [];
    foreach ($uploads as $u) {
        $name = bin2hex(random_bytes(16)) . '.bin';
        if (!@move_uploaded_file($u['tmp'], $dir . '/' . $name)) {
            companyDeleteStored($token, array_column($stored, 'stored_name'));
            throw new RuntimeException('COMPANY_UPLOAD_MOVE');
        }
        @chmod($dir . '/' . $name, 0640);
        $stored[] = ['orig_name' => $u['name'], 'stored_name' => $name, 'mime' => $u['mime'], 'size' => $u['size']];
    }
    return $stored;
}

function companyDeleteStored(string $token, array $storedNames): void
{
    foreach ($storedNames as $name) {
        if (preg_match('/^[a-f0-9]{32}\.bin$/D', (string)$name)) { @unlink(companyRequestDir($token) . '/' . $name); }
    }
    @rmdir(companyRequestDir($token));   // ينجح فقط إن فرغ المجلد
}

/** يرسل الملف للتنزيل فقط: لا يُعرض داخل الصفحة ولا يُخمَّن نوعه */
function companyStreamFile(string $token, array $file): void
{
    $path = companyRequestDir($token) . '/' . $file['stored_name'];
    if (!preg_match('/^[a-f0-9]{32}\.bin$/D', $file['stored_name']) || !is_file($path)) { throw new CompanyError('not_found', 404); }
    $ext = strtolower(pathinfo($file['orig_name'], PATHINFO_EXTENSION));
    $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $file['orig_name']);
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: ' . (COMPANY_DOWNLOAD_MIME[$ext] ?? 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($file['orig_name']));
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}
