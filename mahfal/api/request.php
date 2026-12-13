<?php
/**
 * محفل: محرّك طلبات عروض الأسعار. واجهة JSON من النطاق نفسه تستدعيها الصفحات عند /api/request.php.
 *
 * الإجراءات (action): create وget وupdate وfile وdecide. التفاصيل في README.md المجاور.
 * يعمل سواء كان جذر الموقع public_html أو public_html/mahfal، لأن api/../../api هو مجلد api في جذر المستودع.
 */
define('MAHFAL_API', 1);
require_once __DIR__ . '/../../api/db.php';
/* إعدادات محفل السرّية (MAHFAL_EXTERNAL_COSTS وبيانات التحويل): ملف على الخادم وحده، خارج المستودع ومحمي من النشر */
$mahfalPrivate = __DIR__ . '/../../api/config.mahfal.php';
if (is_file($mahfalPrivate)) { require_once $mahfalPrivate; }
unset($mahfalPrivate);
foreach (['strings', 'core', 'pricing', 'quote', 'input', 'order', 'files', 'store', 'mail', 'actions'] as $lib) {
    require_once __DIR__ . '/mahfal-' . $lib . '.php';
}

header('Cache-Control: no-store');

mfGuardBodySize();
$in = mfInput();
$given = $in['lang'] ?? '';
mfLang(in_array($given, ['ar', 'en'], true) ? $given : 'ar');
$action = (string)($in['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/* التنزيل بـ GET ليعمل رابطاً في المتصفح. كل ما عداه POST فقط */
if ($method !== 'POST' && !($method === 'GET' && $action === 'file')) { mfFail('method', 405); }
mahfalEnsureSchema();

$actions = [
    'create' => 'mfActionCreate', 'get' => 'mfActionGet', 'update' => 'mfActionUpdate',
    'file' => 'mfActionFile', 'decide' => 'mfActionDecide',
];
if (!isset($actions[$action])) { mfFail('bad_action', 400); }
$actions[$action]($in);
