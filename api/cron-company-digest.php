<?php
/**
 * التقرير اليومي المجمّع لطلبات صفحة الشركة، سكربت Cron لا نقطة API عادية.
 *
 * سطر Cron المقترح (مرة يوميًا 5:00 UTC = 8:00 صباحًا بتوقيت الرياض):
 *     0 5 * * * php /home/USER/domains/wesalinnovation.sa/public_html/api/cron-company-digest.php
 * أو برابط محروس بمفتاح CRON_SECRET إن لم تدعم الاستضافة تشغيل php:
 *     https://DOMAIN/api/cron-company-digest.php?key=CRON_SECRET
 *
 * يرسل عبر sendMail() إلى CONTACT_TO (أو info@wesalinnovation.sa) ملخصًا بالعربية فيه:
 * الجديد خلال آخر 24 ساعة، والاستشارات خلال 48 ساعة، والمعلّق بلا معالجة منذ أكثر من يومي عمل.
 * إن لم يوجد شيء من الثلاثة لا يرسل شيئًا (ويطبع «لا جديد»). لا إرسال مزدوج في اليوم نفسه:
 * جدول company_digest يحجز اليوم قبل الإرسال، وإن فشل الإرسال يُفرَّغ الحجز ليُعاد في التشغيل التالي.
 * الخيار --print في الطرفية يطبع التقرير بلا إرسال ولا حجز.
 */
require_once __DIR__ . '/db.php';

/* نفس حارس cron-tickets.php: من الطرفية بلا مفتاح، ومن HTTP بمفتاح CRON_SECRET بمقارنة ثابتة الزمن، وإلا 403 صامتة */
if (!defined('CRON_SECRET')) define('CRON_SECRET', '');
if (PHP_SAPI !== 'cli') {
    $key = (string)($_GET['key'] ?? '');
    if (CRON_SECRET === '' || !hash_equals(CRON_SECRET, $key)) {
        http_response_code(403);
        exit;
    }
}

define('COMPANY_API', 1);
/** التقرير نصًا للطرفية: بلا رأس الصفحة ولا سطر المعاينة */
function digestText(string $html): string
{
    $body = preg_replace('#^.*?<body.*?</div>#s', '', $html);
    $text = html_entity_decode(strip_tags(str_replace(['</tr>', '</p>', '<br>'], "\n", $body)), ENT_QUOTES, 'UTF-8');
    return trim(preg_replace('/(\s*\n)[\s\x{A0}]*/u', "\n", $text));
}

foreach (['lib', 'slots', 'files', 'mail', 'actions', 'digest'] as $lib) { require_once __DIR__ . '/company-' . $lib . '.php'; }
companyEnsureSchema();

$dry = PHP_SAPI === 'cli' && in_array('--print', $argv ?? [], true);
if (!$dry) { companyIdemPurge(true); }   // تنظيف مفاتيح idem المنتهية
try {
    $res = companyRunDigest(time(), $dry);
} catch (Throwable $e) {
    companyLog('DIGEST', $e);
    $res = ['status' => 'error'];
}
$line = match ($res['status']) {
    'sent'    => 'sent new=' . $res['counts']['new'] . ' pending=' . $res['counts']['pending'] . ' upcoming=' . $res['counts']['upcoming'],
    'dry'     => $res['subject'] . "\n" . digestText($res['html']),
    'empty'   => 'no news',
    'already' => 'already sent today',
    default   => $res['status'],
};
if (PHP_SAPI === 'cli') { discardStrayOutput(); echo $line . "\n"; } else { out(['ok' => $res['status'] !== 'failed' && $res['status'] !== 'error', 'status' => $res['status']]); }
