<?php

namespace App\Support;

use App\Mail\LoginCodeMail;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\RateLimiter;

/**
 * رمز من ستة أرقام يُرسل إلى البريد الشخصي. تُحفظ بصمته في الجلسة (على الخادم)،
 * فلا يصلح إلا للمتصفح الذي طلبه.
 */
class EmailCode
{
    private const KEY = 'email_code';

    private const LOGIN = 'login';

    private const PER_WINDOW = 5;

    /**
     * يرسل رمزًا جديدًا، إلا إذا أُرسل رمز قبل قليل أو كثر الطلب على هذا الحساب.
     *
     * @param  string  $for  ما يُستعمل له الرمز، فلا يوقّع رمز الدخول عقدًا
     * @param  (Closure(string): LoginCodeMail)|null  $mail
     * @return 'wait'|'limit'|'mail_failed'|null سبب عدم الإرسال، أو لا شيء إن أُرسل.
     */
    public static function send(User $user, string $for = self::LOGIN, ?Closure $mail = null): ?string
    {
        $limiter = 'email-code:'.$user->id;

        if (! self::canResend($user)) {
            return 'wait';
        }

        if (RateLimiter::tooManyAttempts($limiter, self::PER_WINDOW)) {
            return 'limit';
        }

        RateLimiter::hit($limiter, config('portal.lock_minutes') * 60);
        $code = (string) random_int(100000, 999999);

        $message = $mail === null ? new LoginCodeMail($code) : $mail($code);

        // يُرسل أولًا: إن تعذّر البريد فلا يبقى رمز يقول للمستخدم إنه أُرسل.
        if (! SafeMail::send($user->inbox(), $message->greet($user), $user->locale ?: app()->getLocale(), $user->id)) {
            return 'mail_failed';
        }

        session()->put(self::KEY, [
            'user_id' => $user->id,
            'for' => $for,
            'hash' => Hmac::of($code),
            'sent_at' => now()->getTimestamp(),
            'expires_at' => now()->addMinutes(config('portal.code_minutes'))->getTimestamp(),
        ]);

        return null;
    }

    public static function hasActive(User $user, string $for = self::LOGIN): bool
    {
        $stored = self::stored($user);

        return $stored !== null && ($stored['for'] ?? self::LOGIN) === $for && $stored['expires_at'] > now()->getTimestamp();
    }

    public static function check(User $user, string $code, string $for = self::LOGIN): bool
    {
        if (! self::hasActive($user, $for) || ! hash_equals(self::stored($user)['hash'], Hmac::of($code))) {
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
     * @return array{user_id: int, for?: string, hash: string, sent_at: int, expires_at: int}|null
     */
    private static function stored(User $user): ?array
    {
        $stored = session(self::KEY);

        return ($stored['user_id'] ?? null) === $user->id ? $stored : null;
    }
}
