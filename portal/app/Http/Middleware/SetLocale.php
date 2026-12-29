<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * اللغة في ملف تعريف غير مشفّر لا يحمل إلا «ar» أو «en»، ويُقرأ قبل كل شيء، فتبقى
 * بعد الخروج وانتهاء الجلسة وفي صفحات الأخطاء.
 */
class SetLocale
{
    public const LOCALES = ['ar', 'en'];

    public const COOKIE = 'portal_locale';

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->cookies->get(self::COOKIE);

        App::setLocale(in_array($locale, self::LOCALES, true) ? $locale : 'ar');

        return $next($request);
    }

    public static function remember(string $locale): void
    {
        Cookie::queue(self::COOKIE, $locale, 60 * 24 * 365);
    }
}
