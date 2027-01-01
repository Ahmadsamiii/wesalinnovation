<?php

namespace App\Support;

/** صيغة التاريخ مع اسم اليوم في الشاشات والرسائل: «الأربعاء، 30 ديسمبر 2026م». */
final class DayFormat
{
    public static function full(): string
    {
        return self::arabic() ? 'dddd، D MMMM YYYY[م]' : 'dddd, D MMMM YYYY';
    }

    /** «4 يناير 2027م». */
    public static function date(): string
    {
        return self::arabic() ? 'D MMMM YYYY[م]' : 'D MMMM YYYY';
    }

    /** «يناير 2027م» لبطاقات الأيام. */
    public static function month(): string
    {
        return self::arabic() ? 'MMMM YYYY[م]' : 'MMMM YYYY';
    }

    public static function short(): string
    {
        return self::arabic() ? 'dddd، D MMMM' : 'dddd, D MMMM';
    }

    /** «1:20ص» بلا مسافة قبل ص وم. */
    public static function time(bool $seconds = false): string
    {
        return ($seconds ? 'h:mm:ss' : 'h:mm').(self::arabic() ? 'a' : ' A');
    }

    /** «30 ديسمبر 2026، 1:20ص» بلغة الصفحة، أو بلغة الوثيقة إن خالفتها. */
    public static function moment(?string $locale = null): string
    {
        return self::arabic($locale) ? 'D MMMM YYYY، h:mma' : 'D MMMM YYYY, h:mm A';
    }

    private static function arabic(?string $locale = null): bool
    {
        return ($locale ?? app()->getLocale()) === 'ar';
    }
}
