<?php
/* مواعيد الاستشارات: المتاح يُحسب من ثوابت company-lib.php ومن الحجوزات القائمة فقط. */
if (!defined('COMPANY_API')) { http_response_code(404); exit; }

/** المدة بالدقائق من المفتاح (s وm وl) أو من الرقم نفسه إن كان من المدد المعتمدة */
function companyDurMinutes($v): ?int
{
    $key = is_scalar($v) && !is_bool($v) ? trim((string)$v) : '';
    if (isset(COMPANY_DURATIONS[$key])) { return COMPANY_DURATIONS[$key]; }
    if (preg_match('/^[0-9]{1,3}$/D', $key) && in_array((int)$key, COMPANY_DURATIONS, true)) { return (int)$key; }
    return null;
}

/** يوم بصيغة YYYY-MM-DD صحيح فعلاً، بتوقيت الرياض، أو null */
function companyParseDate(string $d): ?DateTimeImmutable
{
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $d)) { return null; }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $d, companyTz());
    return $dt && $dt->format('Y-m-d') === $d ? $dt : null;
}

/** كل بدايات الموعد الممكنة في يوم دوام لمدة معينة، قبل النظر في الحجوزات والمهلة */
function companyDayStarts(int $dur): array
{
    $out = [];
    for ($m = COMPANY_DAY_START; $m + $dur <= COMPANY_DAY_END; $m += COMPANY_STEP) {
        if ($m < COMPANY_BREAK_END && $m + $dur > COMPANY_BREAK_START) { continue; }   // يتقاطع مع الاستراحة
        $out[] = $m;
    }
    return $out;
}

/**
 * البدايات المتاحة في يوم: يوم دوام، ضمن المدى، بعد المهلة، ولا يتقاطع مع عدد حجوزات يبلغ عدد المستشارين.
 * $booked قائمة [بداية, مدة] لحجوزات اليوم. $nowTs وقت الحساب (يُحقن في الاختبار).
 */
function companyOpenStarts(string $date, int $dur, array $booked, int $nowTs, int $advisors = COMPANY_ADVISORS): array
{
    $day = companyParseDate($date);
    if (!$day || !in_array((int)$day->format('w'), COMPANY_WORK_DAYS, true)) { return []; }
    $today = (new DateTimeImmutable('@' . $nowTs))->setTimezone(companyTz())->setTime(0, 0);
    if ($day < $today || $day > $today->modify('+' . COMPANY_MAX_DAYS . ' days')) { return []; }
    $out = [];
    foreach (companyDayStarts($dur) as $start) {
        if ($day->setTime(intdiv($start, 60), $start % 60)->getTimestamp() < $nowTs + COMPANY_MIN_NOTICE_HOURS * 3600) { continue; }
        $busy = 0;
        foreach ($booked as [$bs, $bd]) { if ($bs < $start + $dur && $bs + $bd > $start) { $busy++; } }
        if ($busy < $advisors) { $out[] = $start; }
    }
    return $out;
}

/** حجوزات الاستشارات بين يومين، مفهرسة باليوم. $lock يقفل الصفوف داخل معاملة */
function companyBookedBetween(string $from, string $to, bool $lock = false, int $excludeId = 0): array
{
    $s = db()->prepare('SELECT slot_date, slot_start, slot_dur FROM company_submissions
                        WHERE kind = ? AND status <> ? AND id <> ? AND slot_date BETWEEN ? AND ?' . ($lock ? ' FOR UPDATE' : ''));
    $s->execute(['consult', COMPANY_CANCELLED, $excludeId, $from, $to]);
    $by = [];
    foreach ($s->fetchAll() as $r) { $by[$r['slot_date']][] = [(int)$r['slot_start'], (int)$r['slot_dur']]; }
    return $by;
}

/** أيام الشهر المتاحة: {YYYY-MM-DD: [بدايات]} وتُحذف الأيام بلا موعد */
function companySlotsForMonth(string $month, int $dur, ?int $nowTs = null): array
{
    $nowTs ??= time();
    $first = companyParseDate($month . '-01');
    if (!$first) { throw new CompanyError('bad_month', 400, 'month'); }
    $last = $first->modify('last day of this month');
    $booked = companyBookedBetween($first->format('Y-m-d'), $last->format('Y-m-d'));
    $days = [];
    for ($d = $first; $d <= $last; $d = $d->modify('+1 day')) {
        $key = $d->format('Y-m-d');
        $starts = companyOpenStarts($key, $dur, $booked[$key] ?? [], $nowTs);
        if ($starts) { $days[$key] = $starts; }
    }
    return $days;
}

/** يرمي slot_taken إن لم يكن الموعد متاحاً الآن. مع $lock يقرأ الحجوزات بقفل داخل المعاملة */
function companyAssertSlotOpen(array $slot, bool $lock = false, ?int $nowTs = null, int $excludeId = 0): void
{
    $booked = companyBookedBetween($slot['date'], $slot['date'], $lock, $excludeId)[$slot['date']] ?? [];
    $open = companyOpenStarts($slot['date'], $slot['dur'], $booked, $nowTs ?? time());
    if (!in_array($slot['start'], $open, true)) { throw new CompanyError('slot_taken', 409, 'time'); }
}

/** موعد يحدده الفريق: أي موعد مستقبلي لا يتجاوز عدد المستشارين المتزامنين، بلا قيد المهلة ولا أيام الدوام ولا ساعاتها */
function companyAssertStaffSlot(array $slot, bool $lock = false, ?int $nowTs = null, int $excludeId = 0): void
{
    $day = companyParseDate($slot['date']);
    if (!$day) { throw new CompanyError('bad_date', 400, 'date'); }
    if ($slot['start'] < 0 || $slot['start'] + $slot['dur'] > 1440) { throw new CompanyError('bad_time', 400, 'time'); }
    $startTs = $day->setTime(intdiv($slot['start'], 60), $slot['start'] % 60)->getTimestamp();
    if ($startTs <= ($nowTs ?? time())) { throw new CompanyError('slot_taken', 409, 'time'); }
    $busy = 0;
    foreach (companyBookedBetween($slot['date'], $slot['date'], $lock, $excludeId)[$slot['date']] ?? [] as [$bs, $bd]) {
        if ($bs < $slot['start'] + $slot['dur'] && $bs + $bd > $slot['start']) { $busy++; }
    }
    if ($busy >= COMPANY_ADVISORS) { throw new CompanyError('slot_taken', 409, 'time'); }
}
