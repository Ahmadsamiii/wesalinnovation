<?php

namespace App\Support;

use App\Models\User;

/** من أدخل كلمة مرور صحيحة وبقي عليه التحقق الثنائي. ليس داخلًا بعد. */
class PendingLogin
{
    private const KEY = 'pending_login';

    public static function start(User $user): void
    {
        session()->regenerate(true);
        session()->put(self::KEY, [
            'user_id' => $user->id,
            'at' => now()->getTimestamp(),
            'password' => Hmac::of((string) $user->password),
        ]);
    }

    public static function user(): ?User
    {
        $pending = session(self::KEY);
        $limit = config('portal.pending_login_minutes') * 60;

        if ($pending === null || now()->getTimestamp() - $pending['at'] > $limit) {
            return null;
        }

        $user = User::find($pending['user_id']);

        // تغيّرت كلمة المرور بعد الخطوة الأولى: تبدأ من جديد.
        $current = $user !== null && hash_equals($pending['password'], Hmac::of((string) $user->password));

        return $current && $user->isActive() ? $user : null;
    }

    public static function forget(): void
    {
        session()->forget([self::KEY, 'two_factor_method']);
    }
}
