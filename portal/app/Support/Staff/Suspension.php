<?php

namespace App\Support\Staff;

use App\Enums\AuditAction;
use App\Enums\LinkPurpose;
use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\Audit;
use App\Support\Roles\RoleChanges;
use App\Support\SignIn;
use Illuminate\Support\Facades\DB;

/** لمن ترك العمل: بريد البوابة يصل إلى بريده الشخصي، فإغلاق بريد الشركة لا يكفي. */
class Suspension
{
    /**
     * يوقف الحساب، أو يعيد سبب الرفض.
     *
     * @return 'client'|'self'|'last_admin'|'already'|null
     */
    public static function suspend(User $user, ?User $by): ?string
    {
        return DB::transaction(function () use ($user, $by): ?string {
            RoleChanges::lock();
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $reason = match (true) {
                ! $user->isStaff() => 'client',
                $by !== null && $by->is($user) => 'self',
                $user->status === UserStatus::Suspended => 'already',
                RoleChanges::isLast($user, PortalSystem::Admin, 'system_admin') => 'last_admin',
                default => null,
            };

            if ($reason !== null) {
                return $reason;
            }

            $user->forceFill(['status' => UserStatus::Suspended])->save();
            AccountLinks::revoke($user, LinkPurpose::Invite);
            AccountLinks::revoke($user, LinkPurpose::Reset);
            SignIn::endAllSessions($user);
            Audit::record(AuditAction::AccountSuspended, $user, meta: ['by' => $by?->id ?? Audit::operator()]);

            return null;
        });
    }

    /** يعيد حساب الموظف الموقوف كما كان. */
    public static function restore(User $user, ?User $by): bool
    {
        return DB::transaction(function () use ($user, $by): bool {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (! $user->isStaff() || $user->status !== UserStatus::Suspended) {
                return false;
            }

            $status = $user->activated_at === null ? UserStatus::Invited : UserStatus::Active;
            $user->forceFill(['status' => $status])->save();
            Audit::record(AuditAction::AccountRestored, $user, meta: ['by' => $by?->id ?? Audit::operator()]);

            return true;
        });
    }
}
