<?php

namespace App\Support\Engagements;

/** رقم الهوية الوطنية يبدأ بـ 1 ورقم الإقامة بـ 2. وكل منهما 10 أرقام، آخرها رقم تحقق يكشف الخطأ في الكتابة. */
class IdentityNumber
{
    public static function valid(string $number): bool
    {
        if (preg_match('/^[12]\d{9}$/D', $number) !== 1) {
            return false;
        }

        $sum = 0;

        foreach (str_split($number) as $index => $digit) {
            // المواضع الفردية تُضاعف، وتُجمع خانتا الناتج.
            $sum += $index % 2 === 0 ? array_sum(str_split((string) ((int) $digit * 2))) : (int) $digit;
        }

        return $sum % 10 === 0;
    }
}
