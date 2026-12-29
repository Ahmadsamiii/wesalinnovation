<?php

namespace App\Support;

use App\Mail\LoginCodeMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * رمز من ستة أرقام يُرسل إلى بريد الشركة. تُحفظ بصمته في الجلسة (على الخادم)،
 * فلا يصلح إلا للمتصفح الذي طلبه.
 */
class EmailCode
{
    private const KEY = 'email_code';

    private const PER_WINDOW = 5;

    /** يرسل رمزًا جديدًا، إلا إذا أُرسل رمز قبل قليل أو كثر الطلب على هذا الحساب. */
    public static function send(User $user): bool
    {
        $limiter = 'email-code:'.$user->id;

        if (! self::canResend($user) || RateLimiter::tooManyAttempts($limiter, self::PER_WINDOW)) {
            return false;
        }

        RateLimiter::hit($limiter, config('portal.lock_minutes') * 60);
        $code = (string) random_int(100000, 999999);

        // يُرسل أولًا: إن تعذّر البريد فلا يبقى رمز يقول للمستخدم إنه أُرسل.
        Mail::to($user->email)->locale(app()->getLocale())->send(new LoginCodeMail($code));
        session()->put(self::KEY, [
            'user_id' => $user->id,
            'hash' => Hmac::of($code),
            'sent_at' => now()->getTimestamp(),
            'expires_at' => now()->addMinutes(config('portal.code_minutes'))->getTimestamp(),
        ]);

        return true;
    }

    public static function hasActive(User $user): bool
    {
        $stored = self::stored($user);

        return $stored !== null && $stored['expires_at'] > now()->getTimestamp();
    }

    public static function check(User $user, string $code): bool
    {
        if (! self::hasActive($user) || ! hash_equals(self::stored($user)['hash'], Hmac::of($code))) {
            return false;
        }

        session()->forget(self::KEY);

        return true;
    }

    private static function canResend(User $user): bool
    {
        $stored = self::stored($user);

        return $stored === null
            || now()->getTimestamp() - $stored['sent_at'] >= config('portal.code_resend_seconds');
    }

    /**
     * @return array{user_id: int, hash: string, sent_at: int, expires_at: int}|null
     */
    private static function stored(User $user): ?array
    {
        $stored = session(self::KEY);

        return ($stored['user_id'] ?? null) === $user->id ? $stored : null;
    }
}
