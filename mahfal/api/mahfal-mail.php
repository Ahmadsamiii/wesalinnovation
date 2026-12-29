<?php
/* بريد محفل: رسالتان لكل حدث، واحدة للعميل بلغة طلبه وواحدة للفريق بالعربية.
   كل ما يدخله المستخدم يُرمَّز بـ htmlspecialchars، وكل ما يدخل ترويسة يُنزع منه السطر الجديد.
   فشل البريد لا يُفشل الطلب: الطلب محفوظ، ويُسجَّل العطل بلا بيانات شخصية. */
if (!defined('MAHFAL_API')) { http_response_code(404); exit; }

const MAHFAL_TEAM_SUBJECT = [
    'created'  => 'طلب جديد {ref}',
    'updated'  => 'تعديل على الطلب {ref}',
    'approved' => 'اعتماد عرض السعر للطلب {ref}',
    'declined' => 'رفض عرض السعر للطلب {ref}',
];
const MAHFAL_TEAM_STATUS = ['received' => 'تم الاستلام', 'quoted' => 'بانتظار قرار العميل', 'approved' => 'معتمد', 'declined' => 'مرفوض'];
const MAHFAL_TEAM_LABEL = [
    'status' => 'الحالة', 'lang' => 'لغة العميل', 'name' => 'الاسم', 'phone' => 'الجوال', 'email' => 'البريد',
    'requester' => 'صفة مقدم الطلب', 'entity' => 'الجهة', 'entity_loc' => 'مدينة الجهة وإقليمها',
    'event' => 'الفعالية', 'event_loc' => 'مدينة الفعالية وإقليمها', 'kind' => 'نوع الطلب', 'items' => 'البنود',
    'params' => 'المعاملات', 'description' => 'الوصف', 'files' => 'الملفات', 'quote' => 'عرض السعر',
    'payments' => 'الدفعات', 'external' => 'تكلفة الجهات الخارجية التقديرية', 'decision' => 'القرار',
    'view' => 'رابط الطلب', 'quote_link' => 'رابط عرض السعر', 'expired' => 'تنبيه',
];

function mfEsc($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function mfCityLabel(?string $ar, string $lang): string
{
    $city = $ar !== null ? (mfCities()[$ar] ?? null) : null;
    return $city ? ($lang === 'en' ? $city['en'] : $city['ar']) : (string)$ar;
}

function mfRegionLabel(?string $ar, string $lang): string
{
    foreach (mfCities() as $c) {
        if ($c['region_ar'] === $ar) { return $lang === 'en' ? $c['region_en'] : $c['region_ar']; }
    }
    return (string)$ar;
}

function mfPackLabel(array $row, string $lang): string
{
    return mfText('pack.' . $row['pack'], [], $lang);
}

/** اسم بلغة العرض، ويرجع للعربي إن لم يُكتب الإنجليزي لأنه بيان المستخدم نفسه */
function mfPick(array $row, string $field, string $lang): string
{
    $en = (string)($row[$field . '_en'] ?? '');
    return $lang === 'en' && $en !== '' ? $en : (string)($row[$field . '_ar'] ?? '');
}

function mfMailTable(array $pairs): string
{
    $rows = '';
    foreach ($pairs as [$label, $valueHtml]) {
        $rows .= '<tr><td style="padding:6px 12px;color:#555;vertical-align:top;white-space:nowrap">' . mfEsc($label)
              . '</td><td style="padding:6px 12px">' . $valueHtml . '</td></tr>';
    }
    return '<table style="border-collapse:collapse;border:1px solid #ddd;margin:12px 0">' . $rows . '</table>';
}

function mfMailButton(string $url, string $label): string
{
    return '<p><a href="' . mfEsc($url) . '" style="display:inline-block;padding:10px 18px;background:#1f5d4b;color:#fff;'
         . 'text-decoration:none;border-radius:6px">' . mfEsc($label) . '</a></p>';
}

function mfMailWrap(string $lang, string $inner): string
{
    $dir = $lang === 'en' ? 'ltr' : 'rtl';
    return '<div dir="' . $dir . '" lang="' . $lang . '" style="font-family:Tahoma,Arial,sans-serif;line-height:1.8;color:#1a1a1a;max-width:600px">'
         . '<p style="font-size:18px;font-weight:bold;margin:0 0 12px">' . mfEsc(mfText('mail.brand', [], $lang)) . '</p>'
         . $inner . '</div>';
}

function mfMoneyLine(float $v, string $lang): string
{
    return $lang === 'en' ? 'SAR ' . number_format($v, 2) : number_format($v, 2) . ' ريال';
}

/** حجم الفعالية للباقة، أو null للطلب المخصص */
function mfPackSize(array $row, string $lang): ?string
{
    return isset(mfPricing()['packages'][$row['pack']]) ? mfText('mail.size.' . $row['pack'], [], $lang) : null;
}

/** قائمة «مشمول مع كل باقة» من pricing.json، للباقات فقط وبلا أسعار */
function mfIncludedList(array $row, string $lang): string
{
    $items = mfPricing()['included_in_all'] ?? [];
    if (!isset(mfPricing()['packages'][$row['pack']]) || !$items) { return ''; }
    $li = '';
    foreach ($items as $it) { $li .= '<li>' . mfEsc($it[$lang] ?? $it['ar'] ?? '') . '</li>'; }
    return '<p style="margin:12px 0 4px"><b>' . mfEsc(mfText('mail.included', [], $lang)) . '</b></p><ul style="margin:0 0 12px">' . $li . '</ul>';
}

/** صفوف ملخص الطلب للعميل */
function mfCustomerSummary(array $row, ?array $quote, string $lang): string
{
    $pairs = [
        [mfText('mail.l.ref', [], $lang), '<b>' . mfEsc($row['ref']) . '</b>'],
        [mfText('mail.l.event', [], $lang), mfEsc(mfPick($row, 'event', $lang))],
        [mfText('mail.l.city', [], $lang), mfEsc(mfCityLabel($row['event_city'], $lang))],
        [mfText('mail.l.kind', [], $lang), mfEsc(mfPackLabel($row, $lang))],
    ];
    if ($size = mfPackSize($row, $lang)) { $pairs[] = [mfText('mail.l.size', [], $lang), mfEsc($size)]; }
    if ($quote) {
        $pairs[] = [mfText('mail.l.total', [], $lang), mfEsc(mfMoneyLine((float)$quote['total'], $lang))];
        $pairs[] = [mfText('mail.l.valid', [], $lang), mfEsc($quote['valid_until'])];
    }
    return mfMailTable($pairs) . mfIncludedList($row, $lang);
}

function mfCustomerLinks(array $row, ?array $quote, string $lang): string
{
    $links = mfLinks($row['token'], $lang);
    $html = mfMailButton($links['view'], mfText('mail.link_view', [], $lang));
    return $quote ? $html . mfMailButton($links['quote'], mfText('mail.link_quote', [], $lang)) : $html;
}

/** نص بريد العميل لكل حدث. يعيد [العنوان، المحتوى] */
function mfCustomerMail(string $kind, array $ctx): array
{
    $row = $ctx['row'];
    $lang = $row['lang'];
    $quote = $ctx['quote'];
    $vars = ['ref' => $row['ref'], 'name' => $row['name']];
    $inner = '<p>' . mfEsc(mfText('mail.hello', $vars, $lang)) . '</p>';
    if ($kind === 'approved') {
        $inner .= '<p>' . mfEsc(mfText('mail.approved.body', [], $lang)) . '</p>';
    } elseif ($kind === 'declined') {
        $inner .= mfDeclinedBody($row, $lang);
    } else {
        $inner .= '<p>' . mfEsc(mfText("mail.$kind.intro", $vars, $lang)) . '</p>' . mfCreatedNext($ctx, $lang);
    }
    $inner .= mfCustomerSummary($row, $quote, $lang);
    if (in_array($kind, ['created', 'updated'], true)) {
        $inner .= mfCustomerLinks($row, $quote, $lang) . '<p style="color:#666;font-size:13px">' . mfEsc(mfText('mail.keep', [], $lang)) . '</p>';
    }
    return [mfHeaderSafe(mfText("mail.$kind.subject", $vars, $lang)), mfMailWrap($lang, $inner)];
}

function mfCreatedNext(array $ctx, string $lang): string
{
    $quote = $ctx['quote'];
    $html = '';
    if (!empty($ctx['quote_changed']) && $quote) {
        $html .= '<p>' . mfEsc(mfText('mail.quote_changed', ['total' => number_format((float)$quote['total'], 2), 'valid' => $quote['valid_until']], $lang)) . '</p>';
    }
    return $html . '<p>' . mfEsc(mfText($quote ? 'mail.next_quote' : 'mail.next_noquote', [], $lang)) . '</p>';
}

function mfDeclinedBody(array $row, string $lang): string
{
    $reason = mfText('reason.' . $row['decision_reason'], [], $lang);
    $html = '<p>' . mfEsc(mfText('mail.declined.body', ['reason' => $reason], $lang)) . '</p>';
    if ((string)$row['decision_note'] !== '') {
        $html .= '<p>' . nl2br(mfEsc(mfText('mail.declined.note', ['note' => $row['decision_note']], $lang))) . '</p>';
    }
    return $html;
}

/* ---------- بريد الفريق (عربي دائماً) ---------- */

function mfTeamItems(array $row): string
{
    $extras = mfJsonDecode($row['items']);
    $names = array_map(fn($id) => mfPricing()['items'][$id]['ar'] ?? $id, mfPricing()['packages'][$row['pack']]['items'] ?? []);
    foreach ($extras as $id) {
        $names[] = (isset(mfPricing()['packages'][$row['pack']]) ? 'إضافة: ' : '') . (mfPricing()['items'][$id]['ar'] ?? $id);
    }
    return $names ? mfEsc(implode('، ', $names)) : '-';
}

/** الأيام والكميات الفعلية: كميات الباقة من pricing.json ثم كميات البنود المختارة */
function mfTeamParams(array $row): string
{
    $p = mfJsonDecode($row['params']);
    $parts = ['الأيام: ' . (int)($p['days'] ?? mfPricing()['defaults']['days'])];
    foreach (mfPricing()['packages'][$row['pack']]['qty'] ?? [] as $id => $qty) {
        $parts[] = mfPricing()['items'][$id]['ar'] . ' (ضمن الباقة): ' . number_format($qty);
    }
    foreach ($p['qty'] ?? [] as $id => $qty) {
        $parts[] = (mfPricing()['items'][$id]['ar'] ?? $id) . ': ' . number_format((int)$qty);
    }
    return mfEsc(implode('، ', $parts));
}

function mfTeamQuoteRows(?array $quote): array
{
    if (!$quote) { return [['عرض السعر', 'لا يوجد عرض آلي. يلزم إعداده يدويًا.']]; }
    $pay = '';
    foreach ($quote['payments'] as $p) {
        $pay .= mfEsc(mfText('pay.' . $p['label_key'], [], 'ar') . ': ' . $p['percent'] . '% = ' . mfMoneyLine((float)$p['amount'], 'ar')
              . ' (' . mfText('due.' . $p['due_key'], [], 'ar') . ')') . '<br>';
    }
    $covers = $quote['first_payment_covers_external'] ? 'تغطي الدفعة الأولى التكلفة الخارجية' : 'الدفعة الأولى لا تغطي التكلفة الخارجية';
    return [
        [MAHFAL_TEAM_LABEL['quote'], mfEsc($quote['number'] . ' | الإجمالي ' . mfMoneyLine((float)$quote['total'], 'ar') . ' | صالح حتى ' . $quote['valid_until'])],
        [MAHFAL_TEAM_LABEL['payments'], $pay . mfEsc($covers)],
        [MAHFAL_TEAM_LABEL['external'], mfExternalCosts() === null ? 'غير مضبوطة على الخادم' : mfEsc(mfMoneyLine((float)$quote['external_cost_estimate'], 'ar'))],
    ];
}

function mfTeamFiles(array $files): string
{
    if (!$files) { return '0'; }
    return count($files) . '<br>' . implode('<br>', array_map(fn($f) => mfEsc($f['orig_name']), $files));
}

function mfTeamPeopleRows(array $row): array
{
    $L = MAHFAL_TEAM_LABEL;
    $rows = [
        [$L['status'], mfEsc(MAHFAL_TEAM_STATUS[$row['status']] ?? $row['status'])],
        [$L['lang'], $row['lang'] === 'en' ? 'English' : 'العربية'],
        [$L['name'], mfEsc($row['name'])], [$L['phone'], mfEsc($row['phone'])], [$L['email'], mfEsc($row['email'])],
        [$L['requester'], $row['requester_type'] === 'entity' ? 'جهة' : 'فرد'],
    ];
    if ($row['requester_type'] === 'entity') {
        $rows[] = [$L['entity'], mfEsc($row['entity_ar'] . ($row['entity_en'] ? ' | ' . $row['entity_en'] : ''))];
        $rows[] = [$L['entity_loc'], mfEsc($row['entity_city'] . ' | ' . $row['entity_region'])];
    }
    return $rows;
}

function mfTeamRequestRows(array $row, array $files): array
{
    $L = MAHFAL_TEAM_LABEL;
    return [
        [$L['event'], mfEsc($row['event_ar'] . ($row['event_en'] ? ' | ' . $row['event_en'] : ''))],
        [$L['event_loc'], mfEsc($row['event_city'] . ' | ' . $row['event_region'])],
        [$L['kind'], mfEsc(mfPackLabel($row, 'ar'))], [$L['items'], mfTeamItems($row)], [$L['params'], mfTeamParams($row)],
        [$L['description'], nl2br(mfEsc((string)$row['description'])) ?: '-'], [$L['files'], mfTeamFiles($files)],
    ];
}

function mfTeamDecisionRows(array $row, ?array $quote): array
{
    $rows = [];
    if ($row['decision_reason']) {
        $rows[] = [MAHFAL_TEAM_LABEL['decision'], mfEsc(mfText('reason.' . $row['decision_reason'], [], 'ar')
                . ((string)$row['decision_note'] !== '' ? ' | ' . $row['decision_note'] : ''))];
    }
    if ($quote && $row['status'] === 'approved' && $quote['valid_until'] < gmdate('Y-m-d')) {
        $rows[] = [MAHFAL_TEAM_LABEL['expired'], 'انتهت صلاحية العرض قبل الاعتماد، راجع الأسعار قبل المتابعة.'];
    }
    return $rows;
}

function mfTeamMail(string $kind, array $ctx): array
{
    $row = $ctx['row'];
    $links = mfLinks($row['token'], ($row['lang'] ?? 'ar') === 'en' ? 'en' : 'ar');
    $rows = array_merge(
        mfTeamPeopleRows($row), mfTeamRequestRows($row, $ctx['files']), mfTeamQuoteRows($ctx['quote']),
        mfTeamDecisionRows($row, $ctx['quote']),
        [[MAHFAL_TEAM_LABEL['view'], mfEsc($links['view'])], [MAHFAL_TEAM_LABEL['quote_link'], mfEsc($links['quote'])]]
    );
    $subject = 'محفل: ' . strtr(MAHFAL_TEAM_SUBJECT[$kind], ['{ref}' => $row['ref']]);
    return [mfHeaderSafe($subject), mfMailWrap('ar', '<p><b>' . mfEsc($row['ref']) . '</b></p>' . mfMailTable($rows))];
}

/* ---------- الإرسال ---------- */

/** يكتب الرسالة ملف eml بدل إرسالها حين يُعرَّف MAHFAL_MAIL_DEBUG_DIR (للاختبار فقط) */
function mfMailToDebugDir(string $to, string $subject, string $html): void
{
    $dir = rtrim(MAHFAL_MAIL_DEBUG_DIR, '/');
    if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
    $eml = "To: $to\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\nX-Plain-Subject: $subject\r\n"
         . "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n" . $html;
    @file_put_contents($dir . '/' . gmdate('His') . '-' . bin2hex(random_bytes(4)) . '.eml', $eml);
}

function mfSendMail(string $to, string $subject, string $html): void
{
    $to = mfHeaderSafe($to);
    $subject = mfHeaderSafe($subject);
    try {
        if (defined('MAHFAL_MAIL_DEBUG_DIR')) { mfMailToDebugDir($to, $subject, $html); return; }
        if (!sendMail($to, $subject, $html, ['copy' => true])) { error_log('MAHFAL_MAIL_FAIL: لم يُرسل البريد'); }
    } catch (Throwable $e) {
        error_log('MAHFAL_MAIL_FAIL: ' . get_class($e));
    }
}

/**
 * يرسل بريدي الحدث. $kind: created وupdated وapproved وdeclined.
 * $ctx: row (صف الطلب) وfiles وquote (المخزَّن بكل تكاليفه) وquote_changed.
 */
function mfNotify(string $kind, array $ctx): void
{
    [$subject, $html] = mfCustomerMail($kind, $ctx);
    mfSendMail($ctx['row']['email'], $subject, $html);
    [$subject, $html] = mfTeamMail($kind, $ctx);
    mfSendMail(CONTACT_TO, $subject, $html);
}
