<?php

namespace App\Support;

/**
 * بصمة مفتاحية للرموز والروابط: لا يفيد تسرّب قاعدة البيانات وحدها في تخمين رمز
 * قصير، لأن مفتاح التطبيق محفوظ خارجها.
 */
class Hmac
{
    public static function of(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
