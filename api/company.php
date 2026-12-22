<?php
/**
 * واجهة صفحة الشركة: طلب خدمة، حجز استشارة، رسالة تواصل، وتتبعها برقم مرجعي. تردّ بـ JSON دائماً.
 *
 *   POST ?action=request   طلب خدمة (JSON أو multipart، ملف اختياري باسم file)
 *   GET  ?action=slots     المواعيد المتاحة: dur=s|m|l و month=YYYY-MM
 *   POST ?action=consult   حجز استشارة (يردّ 409 slot_taken إن لم يتح الموعد)
 *   POST ?action=contact   رسالة تواصل (multipart، حتى 5 ملفات باسم files[])
 *   GET  ?action=track     ref وt (أو token): حالة الطلب ومراحله
 *   GET  ?action=download  ref وt وn (رقم الملف يبدأ من 1): تنزيل مرفق
 *   GET  ?action=staff_list، POST staff_update، GET staff_download: للفريق، بجلسة موظف
 *
 * الرد: {ok:true,...} أو {ok:false,error,code,field?} بلغة الحقل lang (ar أو en).
 * المنطق في api/company-*.php، وجداوله في COMPANY_SCHEMA وبنسخة في schema.sql.
 */
define('COMPANY_API', 1);
require_once __DIR__ . '/db.php';
foreach (['lib', 'slots', 'files', 'mail', 'actions'] as $lib) { require_once __DIR__ . '/company-' . $lib . '.php'; }

header('Cache-Control: no-store');

const COMPANY_ACTIONS = [
    'request' => ['POST', 'companyActionRequest'], 'consult' => ['POST', 'companyActionConsult'], 'contact' => ['POST', 'companyActionContact'],
    'slots' => ['GET', 'companyActionSlots'], 'track' => ['GET', 'companyActionTrack'], 'download' => ['GET', 'companyActionDownload'],
    'staff_list' => ['GET', 'companyActionStaffList'], 'staff_update' => ['POST', 'companyActionStaffUpdate'],
    'staff_download' => ['GET', 'companyActionStaffDownload'],
];

/** فحص الحجم قبل قراءة الجسم. تجاوز post_max_size يُفرغ الحقول فيُكشف هنا أيضاً */
function companyGuardBodySize(string $action): void
{
    $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    $multipart = stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') === 0;
    $files = (COMPANY_FILE_LIMIT[$action] ?? 0) * COMPANY_MAX_FILE_BYTES;
    if ($len > ($multipart ? $files + 262144 : COMPANY_MAX_JSON_BYTES)) { throw new CompanyError('too_large', 413); }
    if ($multipart && $len > 0 && !$_POST && !$_FILES) { throw new CompanyError('too_large', 413); }
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = (string)($_GET['action'] ?? '');
    /* اللغة تُضبط مبكرًا: حقل lang في الرابط، وإلا ترويسة Accept-Language (أول لغة مذكورة)، وإلا العربية */
    $accept = strtolower(trim((string)(preg_split('/[,;]/', (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''))[0] ?? '')));
    companyLang(isset($_GET['lang']) ? ($_GET['lang'] === 'en' ? 'en' : 'ar') : (str_starts_with($accept, 'en') ? 'en' : 'ar'));
    if (!isset(COMPANY_ACTIONS[$action])) { throw new CompanyError('bad_action', 400); }
    [$verb, $handler] = COMPANY_ACTIONS[$action];
    if ($method !== $verb) { throw new CompanyError('method', 405); }
    if ($method === 'POST') { companyGuardBodySize($action); }
    $in = $method === 'GET' ? $_GET : ($_POST ?: body());
    if (isset($in['lang'])) { companyLang($in['lang'] === 'en' ? 'en' : 'ar'); }
    companyEnsureSchema();
    companyRateOrFail('company_busy', COMPANY_BUSY_PER_MINUTE, false);
    if (!str_starts_with($action, 'staff_')) { companyReleaseSession(); }   // الإجراءات العامة لا تحتاج الجلسة أبدًا: لا تحجز قفلها عن طلبات الزائر الأخرى
    $handler($in);
} catch (CompanyError $e) {
    companyFail($e->errCode, $e->status, $e->field);
} catch (Throwable $e) {
    companyLog('FATAL', $e);
    companyFail('server', 500);
}
