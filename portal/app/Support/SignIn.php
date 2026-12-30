<?php

namespace App\Support;

use App\Enums\AuditAction;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

class SignIn
{
    public const LOOK_COOKIE = 'portal_look';

    public static function complete(User $user): void
    {
        PendingLogin::forget();
        LoginThrottle::clear($user->email);
        Auth::login($user);
        session()->regenerate(true);

        $now = now()->getTimestamp();
        session()->put(['auth.started_at' => $now, 'auth.seen_at' => $now]);

        $user->forceFill(['last_login_at' => now()])->save();
        // تُعرض في الزيارة القادمة على هذا الجهاز صورة تطابق صاحب الحساب.
        Cookie::queue(self::LOOK_COOKIE, $user->look(), 60 * 24 * 365);
        // تفتح البوابة بلغة صاحب الحساب المحفوظة على أي جهاز، ويغيّرها من زر اللغة.
        if ($user->locale !== null) {
            SetLocale::remember($user->locale);
        }
        // وبمظهره، فلا يبقى على الجهاز مظهر من استعمله قبله.
        Theme::remember($user->theme ?? Theme::LIGHT);

        Audit::record(AuditAction::LoginSucceeded, $user);
    }

    /** يخرج صاحب الحساب من كل أجهزته، مثلًا بعد تغيير كلمة المرور. */
    public static function endAllSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }
}
