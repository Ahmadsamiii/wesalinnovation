<?php
/* بريد صفحة الشركة: رسالة للفريق بالعربية بكل التفاصيل، ورسالة تأكيد لمقدّم الطلب بلغته.
   كل ما يدخله المستخدم يُرمَّز بـ htmlspecialchars، وما يدخل الترويسة يُنزع منه السطر الجديد.
   فشل البريد لا يُفشل الطلب: يُسجَّل العطل بلا بيانات شخصية. */
if (!defined('COMPANY_API')) { http_response_code(404); exit; }

function companySiteUrl(): string { return rtrim(defined('SITE_URL') ? SITE_URL : 'https://wesalinnovation.sa', '/'); }

function companyTeamAddress(): string { return defined('CONTACT_TO') && CONTACT_TO !== '' ? CONTACT_TO : 'info@wesalinnovation.sa'; }

function companyTrackUrl(string $ref, string $token, string $lang): string
{
    return companySiteUrl() . ($lang === 'en' ? '/en/track/' : '/track/') . '?ref=' . rawurlencode($ref) . '&t=' . $token;
}

/** رابط شاشة الفريق للطلب. بلا رمز التتبع: الفريق يدخل بحسابه */
function companyStaffUrl(string $ref): string
{
    return companySiteUrl() . '/staff-requests.html?ref=' . rawurlencode($ref);
}

/** جسم البريد للإرسال: أسطر قصيرة (لا سطر فوق 900 بايت فيقطعه SMTP) ونهايات \r\n.
 *  الفواصل عند نهاية الصفوف والفقرات وعند المسافات، والكلمة الطويلة بلا مسافات تُقطع. smtpSend لا يُعدَّل */
function companyMailBody(string $html): string
{
    $html = str_replace(["\r\n", "\r"], "\n", $html);
    $html = preg_replace('#(</tr>|</p>|</table>|</div>|</h3>|<br\s*/?>)#i', "$1\n", $html) ?? $html;
    $lines = [];
    foreach (explode("\n", $html) as $line) {
        if (strlen($line) <= 900) { $lines[] = $line; continue; }
        $cur = '';
        foreach (explode(' ', $line) as $w) {
            foreach (strlen($w) > 800 ? mb_str_split($w, 150) : [$w] as $piece) {
                if ($cur !== '' && strlen($cur) + 1 + strlen($piece) > 900) { $lines[] = $cur; $cur = $piece; }
                else { $cur = $cur === '' ? $piece : $cur . ' ' . $piece; }
            }
        }
        $lines[] = $cur;
    }
    return implode("\r\n", $lines);
}

/** sendMail() بجسم مطبَّع الأسطر */
function companySendMail(string $to, string $subject, string $html): bool
{
    return sendMail($to, $subject, companyMailBody($html), ['copy' => true]);
}

function companyHeaderSafe(string $s): string { return trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s) ?? ''); }

/** الموعد نصاً: 2026-12-08 الساعة 09:00 بتوقيت الرياض (45 دقيقة) */
const COMPANY_DAY_NAMES = [
    'ar' => ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'],
    'en' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
];
const COMPANY_MONTH_NAMES = [
    'ar' => ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'],
    'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
];

/** التاريخ باسم اليوم والشهر: «الأحد 27 ديسمبر 2026» أو «Sunday, 27 December 2026» (أرقام لاتينية) */
function companyDateLong(string $date, string $lang): string
{
    $d = companyParseDate($date);
    if (!$d) { return $date; }
    $day = COMPANY_DAY_NAMES[$lang][(int)$d->format('w')];
    $rest = (int)$d->format('j') . ' ' . COMPANY_MONTH_NAMES[$lang][(int)$d->format('n') - 1] . ' ' . $d->format('Y');
    return $lang === 'en' ? $day . ', ' . $rest : $day . ' ' . $rest;
}

function companySlotText(array $slot, string $lang): string
{
    $t = sprintf('%02d:%02d', intdiv($slot['start'], 60), $slot['start'] % 60);
    return companyDateLong($slot['date'], $lang) . ' ' . companyText('mail.at', [], $lang) . ' ' . $t . ' ' . companyText('mail.riyadh', [], $lang)
         . ' (' . companyText('mail.minutes', ['n' => $slot['dur']], $lang) . ')';
}

function companyMailTable(array $pairs): string
{
    $rows = '';
    foreach ($pairs as [$label, $valueHtml]) {
        $rows .= '<tr><td style="padding:6px 12px;color:#555;vertical-align:top;white-space:nowrap">' . companyEsc($label)
              . '</td><td style="padding:6px 12px">' . $valueHtml . '</td></tr>';
    }
    return '<table style="border-collapse:collapse;border:1px solid #ddd;margin:12px 0">' . $rows . '</table>';
}

function companyMailWrap(string $lang, string $inner): string
{
    return '<div dir="' . ($lang === 'en' ? 'ltr' : 'rtl') . '" lang="' . $lang . '" style="font-family:Tahoma,Arial,sans-serif;line-height:1.8;color:#1a1a1a;max-width:600px">'
         . '<p style="font-size:18px;font-weight:bold;margin:0 0 12px">' . companyEsc(companyText('mail.brand', [], $lang)) . '</p>'
         . $inner . '</div>';
}

/** رسالة تأكيد مقدّم الطلب: [الموضوع, HTML] */
function companyBuildUserMail(array $row, array $slot = null): array
{
    $lang = $row['lang'];
    $kind = $row['kind'];
    $pairs = [[companyText('mail.ref', [], $lang), '<b dir="ltr">' . companyEsc($row['ref']) . '</b>']];
    if ($kind === 'consult' && $slot) { $pairs[] = [companyText('mail.when', [], $lang), companyEsc(companySlotText($slot, $lang))]; }
    $url = companyTrackUrl($row['ref'], $row['token'], $lang);
    $html = '<p>' . companyEsc(companyText('mail.hello', ['name' => $row['name']], $lang)) . '</p>'
          . '<p>' . companyEsc(companyText('mail.body.' . $kind, [], $lang)) . '</p>'
          . companyMailTable($pairs)
          . '<p><a href="' . companyEsc($url) . '" style="display:inline-block;padding:10px 18px;background:#282692;color:#fff;text-decoration:none;border-radius:6px">'
          . companyEsc(companyText('mail.track', [], $lang)) . '</a></p>'
          . '<p style="color:#555">' . companyEsc(companyText('mail.track_note', [], $lang)) . '</p>';
    return [companyHeaderSafe(companyText('mail.subject.' . $kind, ['ref' => $row['ref']], $lang)), companyMailWrap($lang, $html)];
}

/** رسالة الفريق بالعربية: كل التفاصيل ورابط الشاشة الداخلية، بلا رمز التتبع */
function companyBuildTeamMail(array $row, array $data, ?array $slot, array $files): array
{
    $ar = 'ar';
    $pairs = [
        ['الرقم المرجعي', '<b dir="ltr">' . companyEsc($row['ref']) . '</b>'],
        ['النوع', companyEsc(companyLabel('kind', $row['kind'], $ar))],
        ['لغة مقدم الطلب', $row['lang'] === 'en' ? 'English' : 'العربية'],
        ['الاسم', companyEsc($row['name'])],
        ['الجوال', '<span dir="ltr">' . companyEsc($row['phone']) . '</span>'],
        ['البريد', '<span dir="ltr">' . companyEsc($row['email']) . '</span>'],
    ];
    if (!empty($row['gender'])) { $pairs[] = ['الجنس', companyEsc(companyLabel('gender', $row['gender'], $ar))]; }
    if ($row['kind'] === 'request') {
        $pairs[] = ['الصفة', companyEsc(companyLabel('capacity', (string)($data['capacity'] ?? ''), $ar))];
        if (!empty($data['company_en'])) { $pairs[] = ['الشركة بالإنجليزية', '<span dir="ltr">' . companyEsc($data['company_en']) . '</span>']; }
        if (!empty($data['company_ar'])) { $pairs[] = ['الشركة بالعربية', companyEsc($data['company_ar'])]; }
        $place = array_filter([!empty($data['country']) ? companyLabel('country', (string)$data['country'], 'ar') : '', (string)($data['city'] ?? '')], fn($x) => $x !== '');
        if ($place) { $pairs[] = ['الدولة والمدينة', companyEsc(implode('، ', $place))]; }
        $pairs[] = ['الخدمة', companyEsc(companyLabel('service', (string)($data['service'] ?? ''), $ar))];
        $pairs[] = ['التفاصيل', nl2br(companyEsc($row['body']))];
    } elseif ($row['kind'] === 'consult') {
        $pairs[] = ['الموضوع', companyEsc(companyLabel('topic', (string)($data['topic'] ?? ''), $ar))];
        if ($slot) { $pairs[] = ['الموعد', companyEsc(companySlotText($slot, $ar))]; }
        $pairs[] = ['النبذة', nl2br(companyEsc($row['body']))];
    } else {
        $pairs[] = ['نوع الرسالة', companyEsc(companyLabel('type', (string)($data['type'] ?? ''), $ar))];
        $pairs[] = ['الرسالة', nl2br(companyEsc($row['body']))];
    }
    if ($files) {
        $pairs[] = ['المرفقات', implode('<br>', array_map(fn($f) => companyEsc($f['orig_name'] . ' (' . max(1, (int)round($f['size'] / 1024)) . ' KB)'), $files))];
    }
    $url = companyStaffUrl($row['ref']);
    $html = '<p>ورد طلب جديد عبر صفحة الشركة.</p>' . companyMailTable($pairs)
          . '<p><a href="' . companyEsc($url) . '" style="display:inline-block;padding:10px 18px;background:#282692;color:#fff;text-decoration:none;border-radius:6px">فتح الطلب في شاشة الفريق</a></p>';
    $subject = companyLabel('kind', $row['kind'], $ar) . ' جديد ' . $row['ref'];
    return [companyHeaderSafe($subject), companyMailWrap($ar, $html)];
}

/** يرسل الرسالتين بعد حفظ الطلب. أي عطل يُسجَّل بلا بيانات شخصية ولا يوقف الطلب */
function companyNotify(array $row, array $data, ?array $slot, array $files): void
{
    foreach ([[companyTeamAddress(), companyBuildTeamMail($row, $data, $slot, $files)],
              [$row['email'], companyBuildUserMail($row, $slot)]] as $i => [$to, [$subject, $html]]) {
        try {
            if (!companySendMail($to, $subject, $html)) { error_log('WESAL_COMPANY_MAIL_FAIL: ' . $row['ref'] . ($i === 0 ? ' team' : ' user')); }
        } catch (Throwable $e) {
            companyLog('MAIL', $e);
        }
    }
}

/** بريد حدث لمقدّم الطلب بلغته المحفوظة: update (تغيّر الحالة) أو confirmed أو cancelled أو rescheduled للاستشارة.
 *  $row فيه kind وref وtoken وlang وname وstatus. $slot الموعد الحالي و$old السابق عند التعديل. */
function companyBuildEventMail(array $row, string $event, ?array $slot = null, ?array $old = null, bool $showStatus = false): array
{
    $lang = $row['lang'];
    $pairs = [[companyText('mail.ref', [], $lang), '<b dir="ltr">' . companyEsc($row['ref']) . '</b>']];
    if ($event === 'update' || $showStatus) { $pairs[] = [companyText('mail.status', [], $lang), companyEsc(companyLabel('status', $row['status'], $lang))]; }
    if ($old) { $pairs[] = [companyText('mail.old_when', [], $lang), companyEsc(companySlotText($old, $lang))]; }
    if ($slot) { $pairs[] = [companyText('mail.when', [], $lang), companyEsc(companySlotText($slot, $lang))]; }
    $url = companyTrackUrl($row['ref'], $row['token'], $lang);
    $html = '<p>' . companyEsc(companyText('mail.hello', ['name' => $row['name']], $lang)) . '</p>'
          . '<p>' . companyEsc(companyText('mail.body.' . $event, ['status' => companyLabel('status', $row['status'], $lang)], $lang)) . '</p>'
          . companyMailTable($pairs)
          . '<p><a href="' . companyEsc($url) . '" style="display:inline-block;padding:10px 18px;background:#282692;color:#fff;text-decoration:none;border-radius:6px">'
          . companyEsc(companyText('mail.track', [], $lang)) . '</a></p>'
          . '<p style="color:#555">' . companyEsc(companyText('mail.track_note', [], $lang)) . '</p>';
    return [companyHeaderSafe(companyText('mail.subject.' . $event, ['ref' => $row['ref']], $lang)), companyMailWrap($lang, $html)];
}

/** يرسل بريد حدث لمقدّم الطلب. فشله لا يفشل المعاملة ويُسجَّل بلا بيانات شخصية */
function companySendEvent(array $row, string $event, ?array $slot = null, ?array $old = null, bool $showStatus = false): void
{
    try {
        [$subject, $html] = companyBuildEventMail($row, $event, $slot, $old, $showStatus);
        if (!companySendMail($row['email'], $subject, $html)) { error_log('WESAL_COMPANY_MAIL_FAIL: ' . $row['ref'] . ' ' . $event); }
    } catch (Throwable $e) {
        companyLog('MAIL', $e);
    }
}

/** إشعار داخل المنصة لكل موظف نشط (الأدوار المخوّلة بشاشة الطلبات) يظهر في الجرس. الفشل لا يوقف شيئاً */
function companyNotifyStaff(int $id, string $ref, string $kind, string $name, string $detail): void
{
    try {
        ensureNotifications();
        $in = implode(',', array_fill(0, count(COMPANY_STAFF_ROLES), '?'));
        $s = db()->prepare("SELECT id FROM users WHERE role IN ($in) AND status = 'active'");
        $s->execute(COMPANY_STAFF_ROLES);
        $title = companyLabel('kind', $kind, 'ar') . ' جديد ' . $ref;
        $body = $name . ($detail !== '' ? ' | ' . $detail : '');
        foreach ($s->fetchAll() as $u) { notify((int)$u['id'], 'company_' . $kind, $title, $body, '/staff-requests.html?id=' . $id); }
    } catch (Throwable $e) {
        companyLog('NOTIFY', $e);
    }
}

/** سطر وصف قصير للإشعار الداخلي: الخدمة أو الموعد أو نوع الرسالة، بلا جوال ولا بريد */
function companyNotifyDetail(string $kind, array $data, ?array $slot): string
{
    return match ($kind) {
        'request' => companyLabel('service', (string)($data['service'] ?? ''), 'ar'),
        'consult' => $slot ? companySlotText($slot, 'ar') : '',
        default   => companyLabel('type', (string)($data['type'] ?? ''), 'ar'),
    };
}
