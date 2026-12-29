<?php

namespace App\Support;

use App\Enums\AuditAction;
use App\Models\User;
use Closure;

/** كل فحص لرمز تحقق يمر من هنا: يُحسب من المحاولات ويُسجَّل، أينما كان. */
class CodeAttempt
{
    /**
     * @param  Closure(): bool  $matches
     */
    public static function run(User $user, string $method, Closure $matches): AttemptResult
    {
        if (! LoginThrottle::reserve($user->email)) {
            Audit::record(AuditAction::LoginRefused, $user, meta: ['reason' => 'locked']);

            return AttemptResult::Locked;
        }

        if ($matches()) {
            LoginThrottle::release($user->email);

            return AttemptResult::Passed;
        }

        Audit::record(AuditAction::TwoFactorFailed, $user, meta: ['method' => $method]);

        if (! LoginThrottle::failed($user->email)) {
            return AttemptResult::Wrong;
        }

        Audit::record(AuditAction::LoginLocked, $user);

        return AttemptResult::Locked;
    }
}
