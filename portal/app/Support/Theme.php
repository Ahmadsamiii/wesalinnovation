<?php

namespace App\Support;

use Illuminate\Support\Facades\Cookie;

/**
 * مظهر البوابة: نهاري للجميع مهما كان إعداد الجهاز، وليلي لمن اختاره بنفسه. يُحفظ
 * الاختيار مع الحساب، وفي ملف تعريف غير مشفّر ليظهر قبل الدخول وفي صفحات الأخطاء.
 */
class Theme
{
    public const LIGHT = 'light';

    public const DARK = 'dark';

    public const THEMES = [self::LIGHT, self::DARK];

    public const COOKIE = 'portal_theme';

    public static function current(): string
    {
        return request()->cookies->get(self::COOKIE) === self::DARK ? self::DARK : self::LIGHT;
    }

    public static function remember(string $theme): void
    {
        Cookie::queue(self::COOKIE, $theme, 60 * 24 * 365);
    }
}
