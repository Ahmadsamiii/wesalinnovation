<?php

namespace App\Support\Projects;

use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** أيام العمل: الأحد إلى الخميس، ما عدا الإجازات الرسمية المسجلة. */
class WorkingDays
{
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now('Asia/Riyadh')->toDateString());
    }

    /** اليوم الذي يقع بعد $days يوم عمل من $from، دون $from نفسه. */
    public static function add(CarbonInterface $from, int $days): CarbonImmutable
    {
        $holidays = self::holidays();
        $day = CarbonImmutable::parse($from->toDateString());

        while ($days > 0) {
            $day = $day->addDay();
            $days -= self::isWorking($day, $holidays) ? 1 : 0;
        }

        return $day;
    }

    /**
     * آخر $count أيام عمل حتى $to شاملًا، بترتيبها.
     *
     * @return list<CarbonImmutable>
     */
    public static function before(CarbonInterface $to, int $count): array
    {
        $holidays = self::holidays();
        $day = CarbonImmutable::parse($to->toDateString());
        $days = [];

        while (count($days) < $count) {
            if (self::isWorking($day, $holidays)) {
                array_unshift($days, $day);
            }

            $day = $day->subDay();
        }

        return $days;
    }

    /**
     * أول $count أيام عمل من $from شاملًا، بترتيبها.
     *
     * @return list<CarbonImmutable>
     */
    public static function from(CarbonInterface $from, int $count): array
    {
        $holidays = self::holidays();
        $day = CarbonImmutable::parse($from->toDateString());
        $days = [];

        while (count($days) < $count) {
            if (self::isWorking($day, $holidays)) {
                $days[] = $day;
            }

            $day = $day->addDay();
        }

        return $days;
    }

    /** عدد أيام العمل من $from إلى $to شاملًا الطرفين، وصفر إن لم يبدأ. */
    public static function count(CarbonInterface $from, CarbonInterface $to): int
    {
        $holidays = self::holidays();
        $day = CarbonImmutable::parse($from->toDateString());
        $count = 0;

        while ($day->toDateString() <= $to->toDateString()) {
            $count += self::isWorking($day, $holidays) ? 1 : 0;
            $day = $day->addDay();
        }

        return $count;
    }

    /**
     * @param  array<string, true>  $holidays
     */
    private static function isWorking(CarbonImmutable $day, array $holidays): bool
    {
        return ! $day->isFriday() && ! $day->isSaturday() && ! isset($holidays[$day->toDateString()]);
    }

    /**
     * @return array<string, true>
     */
    private static function holidays(): array
    {
        return Holiday::pluck('date')->mapWithKeys(fn (string $date): array => [substr($date, 0, 10) => true])->all();
    }
}
