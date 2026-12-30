<?php

namespace App\Support\Meetings;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** أيام الاجتماعات وساعاتها بتوقيت الرياض، ونصها بلغة الصفحة. */
class MeetingTime
{
    public const ZONE = 'Asia/Riyadh';

    public static function at(string $date, int $hour): CarbonImmutable
    {
        return CarbonImmutable::parse($date, self::ZONE)->setTime($hour, 0);
    }

    /**
     * كل ساعات البدء في يوم العمل. آخرها يترك للاجتماع مدته قبل نهاية الدوام.
     *
     * @return list<int>
     */
    public static function starts(): array
    {
        return range(config('portal.meeting.from'), config('portal.meeting.to') - (int) ceil(config('portal.meeting.minutes') / 60));
    }

    public static function day(CarbonInterface $day): string
    {
        return self::format($day, 'dddd D MMMM YYYY');
    }

    public static function hour(CarbonInterface $time): string
    {
        return self::format($time, app()->getLocale() === 'ar' ? 'h:mm a' : 'h:mm A');
    }

    public static function range(CarbonInterface $start): string
    {
        $end = $start->copy()->addMinutes(config('portal.meeting.minutes'));

        return __('meetings.range', ['from' => self::hour($start), 'to' => self::hour($end)]);
    }

    public static function format(CarbonInterface $moment, string $format): string
    {
        return $moment->copy()->locale(app()->getLocale())->isoFormat($format);
    }
}
