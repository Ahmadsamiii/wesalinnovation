<?php

namespace App\Support\Duties;

/** عبارات الأيام الباقية على الموعد أو المنقضية منذ حلوله، بلغة الصفحة. */
final class DutyText
{
    /** «بعد 7 أيام»، و«غدًا»، و«اليوم»، و«منذ 3 أيام». */
    public static function left(int $days): string
    {
        return match (true) {
            $days === 0 => __('duties.left.today'),
            $days > 0 => trans_choice('duties.left.ahead', $days, ['days' => $days]),
            default => trans_choice('duties.left.behind', -$days, ['days' => -$days]),
        };
    }
}
