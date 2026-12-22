<?php
/* التقرير اليومي المجمّع لفريق صفحة الشركة. يُبنى هنا ويُرسل من api/cron-company-digest.php.
   المحتوى: الجديد خلال آخر 24 ساعة، والمعلّق غير المعالج منذ أكثر من يومي عمل، والاستشارات خلال 48 ساعة.
   إن لم يوجد شيء من الثلاثة لا يُرسل شيء. */
if (!defined('COMPANY_API')) { http_response_code(404); exit; }

const COMPANY_DIGEST_PENDING_WORKDAYS = 2;   // يومان من أيام الدوام بلا معالجة
const COMPANY_DIGEST_UPCOMING_HOURS = 48;
const COMPANY_DIGEST_MAX_ROWS = 50;          // أقصى صفوف في كل قائمة، والباقي «و N أخرى»

/** حدّ زمني: اللحظة بعد الرجوع $days من أيام الدوام (الأحد إلى الخميس) فعلاً. يُتخطى الجمعة والسبت، ولا يُعدّ اليوم الجاري.
 *  الطلب المعلّق هو ما أُنشئ قبل هذا الحد */
function companyWorkCutoff(int $nowTs, int $days = COMPANY_DIGEST_PENDING_WORKDAYS): int
{
    $ts = $nowTs;
    while ($days > 0) {
        $ts -= 86400;
        if (in_array((int)(new DateTimeImmutable('@' . $ts))->setTimezone(companyTz())->format('w'), COMPANY_WORK_DAYS, true)) { $days--; }
    }
    return $ts;
}

/** صفوف التقرير: [new, pending, upcoming] كل منها قائمة صفوف الطلبات */
function companyDigestRows(int $nowTs): array
{
    $new = $pending = $upcoming = [];
    $since = gmdate('Y-m-d H:i:s', $nowTs - 86400);
    $cutoff = companyWorkCutoff($nowTs);
    $s = db()->prepare("SELECT id, kind, ref, name, status, created_at, slot_date, slot_start, slot_dur FROM company_submissions
                        WHERE status <> ? AND (created_at >= ? OR status IN ('received','booked') OR (kind = 'consult' AND slot_date IS NOT NULL AND slot_date >= ?))
                        ORDER BY created_at");
    $s->execute([COMPANY_CANCELLED, $since, gmdate('Y-m-d', $nowTs - 86400)]);
    foreach ($s->fetchAll() as $r) {
        $createdTs = strtotime($r['created_at'] . ' UTC');
        if ($createdTs >= $nowTs - 86400) { $new[] = $r; }
        elseif (in_array($r['status'], ['received', 'booked'], true) && $createdTs < $cutoff) { $pending[] = $r; }
        if ($r['kind'] === 'consult' && $r['slot_date'] !== null) {
            $startTs = (new DateTimeImmutable($r['slot_date'], companyTz()))->setTime(intdiv((int)$r['slot_start'], 60), (int)$r['slot_start'] % 60)->getTimestamp();
            if ($startTs >= $nowTs && $startTs <= $nowTs + COMPANY_DIGEST_UPCOMING_HOURS * 3600) { $upcoming[] = $r; }
        }
    }
    return [$new, $pending, $upcoming];
}

function companyDigestTable(array $rows, bool $withSlot = false): string
{
    $html = '<table style="border-collapse:collapse;border:1px solid #ddd;margin:8px 0 18px;width:100%"><tr style="background:#f3f0fa">';
    foreach (['الرقم', 'الاسم', 'النوع', 'الحالة', $withSlot ? 'الموعد' : 'وقت الإرسال', 'الرابط'] as $h) { $html .= '<th style="padding:6px 10px;text-align:right">' . companyEsc($h) . '</th>'; }
    $html .= '</tr>';
    $extra = max(0, count($rows) - COMPANY_DIGEST_MAX_ROWS);
    foreach (array_slice($rows, 0, COMPANY_DIGEST_MAX_ROWS) as $r) {
        $when = $withSlot
            ? companySlotText(['date' => $r['slot_date'], 'start' => (int)$r['slot_start'], 'dur' => (int)$r['slot_dur']], 'ar')
            : (new DateTimeImmutable($r['created_at'], new DateTimeZone('UTC')))->setTimezone(companyTz())->format('Y-m-d H:i') . ' (الرياض)';
        $html .= '<tr><td style="padding:6px 10px" dir="ltr">' . companyEsc($r['ref']) . '</td><td style="padding:6px 10px">' . companyEsc($r['name']) . '</td>'
              . '<td style="padding:6px 10px">' . companyEsc(companyLabel('kind', $r['kind'], 'ar')) . '</td>'
              . '<td style="padding:6px 10px">' . companyEsc(companyLabel('status', $r['status'], 'ar')) . '</td>'
              . '<td style="padding:6px 10px">' . companyEsc($when) . '</td>'
              . '<td style="padding:6px 10px"><a href="' . companyEsc(companySiteUrl() . '/staff-requests.html?id=' . (int)$r['id']) . '">فتح</a></td></tr>';
    }
    if ($extra > 0) { $html .= '<tr><td colspan="6" style="padding:6px 10px">و ' . $extra . ' أخرى</td></tr>'; }
    return $html . '</table>';
}

/** التقرير جاهزاً: ['subject', 'html', 'counts'] أو null إن لم يوجد جديد ولا معلّق ولا استشارة قريبة */
function companyBuildDigest(int $nowTs): ?array
{
    [$new, $pending, $upcoming] = companyDigestRows($nowTs);
    if (!$new && !$pending && !$upcoming) { return null; }
    $by = ['request' => 0, 'consult' => 0, 'contact' => 0];
    foreach ($new as $r) { $by[$r['kind']]++; }
    $html = '<p>ملخص صفحة الشركة حتى الآن.</p>'
          . '<p>الجديد خلال آخر 24 ساعة: ' . $by['request'] . ' طلب خدمة، و' . $by['consult'] . ' حجز استشارة، و' . $by['contact'] . ' رسالة.</p>';
    if ($new) { $html .= '<h3>الجديد خلال آخر 24 ساعة</h3>' . companyDigestTable($new); }
    if ($upcoming) { $html .= '<h3>استشارات خلال 48 ساعة</h3>' . companyDigestTable($upcoming, true); }
    if ($pending) { $html .= '<h3>معلّق بلا معالجة منذ أكثر من يومي عمل</h3>' . companyDigestTable($pending); }
    $day = (new DateTimeImmutable('@' . $nowTs))->setTimezone(companyTz())->format('Y-m-d');
    return ['subject' => 'تقرير صفحة الشركة اليومي ' . $day, 'html' => companyMailWrap('ar', $html),
            'counts' => ['new' => count($new), 'pending' => count($pending), 'upcoming' => count($upcoming)], 'day' => $day];
}

/** يرسل تقرير اليوم مرة واحدة. يعيد نص الحالة: sent أو empty أو already أو failed */
function companyRunDigest(int $nowTs, bool $dryRun = false): array
{
    $digest = companyBuildDigest($nowTs);
    if ($digest === null) { return ['status' => 'empty']; }
    if ($dryRun) { return ['status' => 'dry'] + $digest; }
    $claim = db()->prepare('INSERT IGNORE INTO company_digest (day, sent_at) VALUES (?,?)');
    $claim->execute([$digest['day'], gmdate('Y-m-d H:i:s', $nowTs)]);
    if ($claim->rowCount() === 0) { return ['status' => 'already'] + $digest; }
    $ok = false;
    try { $ok = companySendMail(companyTeamAddress(), $digest['subject'], $digest['html']); } catch (Throwable $e) { companyLog('DIGEST', $e); }
    if (!$ok) {
        db()->prepare('DELETE FROM company_digest WHERE day = ?')->execute([$digest['day']]);   // يُعاد الإرسال في التشغيل التالي
        error_log('WESAL_COMPANY_DIGEST_FAIL: ' . $digest['day']);
        return ['status' => 'failed'] + $digest;
    }
    return ['status' => 'sent'] + $digest;
}
