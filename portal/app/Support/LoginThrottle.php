<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * عدّاد واحد لأخطاء كلمة المرور وأخطاء رموز التحقق، مفتاحه البريد سواء وُجد حسابه
 * أم لم يوجد، فلا يكشف الإقفال أي البريدين مسجّل. تُحجز المحاولة قبل الفحص، فيبقى
 * الحد صحيحًا ولو وصلت طلبات كثيرة معًا.
 */
class LoginThrottle
{
    public static function secondsLeft(string $email): int
    {
        $until = (int) Cache::get(self::key($email, 'lock'), 0);

        return max(0, $until - now()->getTimestamp());
    }

    /** يحجز محاولة. false يعني أن الحساب مقفل ولا يُفحص شيء. */
    public static function reserve(string $email): bool
    {
        if (self::secondsLeft($email) > 0) {
            return false;
        }

        Cache::add(self::key($email, 'count'), 0, self::window());

        if (Cache::increment(self::key($email, 'count')) <= config('portal.lock_attempts')) {
            return true;
        }

        self::lock($email);

        return false;
    }

    /** بعد محاولة خاطئة: يقفل عند بلوغ الحد، ويعيد true إن كانت هي التي أقفلت. */
    public static function failed(string $email): bool
    {
        return (int) Cache::get(self::key($email, 'count'), 0) >= config('portal.lock_attempts')
            && self::lock($email);
    }

    /** المحاولة الصحيحة لا تُحتسب. */
    public static function release(string $email): void
    {
        Cache::decrement(self::key($email, 'count'));
    }

    public static function clear(string $email): void
    {
        Cache::forget(self::key($email, 'count'));
        Cache::forget(self::key($email, 'lock'));
    }

    private static function lock(string $email): bool
    {
        $until = self::window();

        return Cache::add(self::key($email, 'lock'), $until->getTimestamp(), $until);
    }

    private static function window(): \DateTimeInterface
    {
        return now()->addMinutes(config('portal.lock_minutes'));
    }

    private static function key(string $email, string $kind): string
    {
        return 'login:'.$kind.':'.Hmac::of(mb_strtolower($email));
    }
}
