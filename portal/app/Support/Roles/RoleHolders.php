<?php

namespace App\Support\Roles;

use App\Enums\AccountKind;
use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Models\RoleAssignment;
use App\Models\RoleBackup;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** من يقوم بالدور الآن: أصحابه المفعّلون، فإن لم يوجد أحد فالبديل. */
class RoleHolders
{
    /**
     * من مُنح الدور باسمه وحسابه مفعّل.
     *
     * @return Collection<int, User>
     */
    public static function granted(PortalSystem $system, string $role): Collection
    {
        $ids = RoleAssignment::where(['system' => $system, 'role' => $role])->select('user_id');

        return self::activeStaff()->whereIn('id', $ids)->orderBy('id')->get();
    }

    /**
     * أصحاب الدور، أو البديل وحده إن كان شاغرًا، أو لا أحد.
     *
     * @return Collection<int, User>
     */
    public static function acting(PortalSystem $system, string $role): Collection
    {
        $granted = self::granted($system, $role);

        return $granted->isNotEmpty() ? $granted : new Collection(array_filter([self::backup($system, $role)]));
    }

    /** البديل المعيّن إن كان حسابه مفعّلًا. */
    public static function backup(PortalSystem $system, string $role): ?User
    {
        $ids = RoleBackup::where(['system' => $system, 'role' => $role])->select('user_id');

        return self::activeStaff()->whereIn('id', $ids)->first();
    }

    /** لا صاحب له، ولو كان له بديل. */
    public static function isVacant(PortalSystem $system, string $role): bool
    {
        return self::granted($system, $role)->isEmpty();
    }

    /**
     * من مُنح الدور ولم يفعّل حسابه بعد. المنصب ليس شاغرًا، وصاحبه في الطريق.
     *
     * @return Collection<int, User>
     */
    public static function invited(PortalSystem $system, string $role): Collection
    {
        $ids = RoleAssignment::where(['system' => $system, 'role' => $role])->select('user_id');

        return User::query()->where(['kind' => AccountKind::Staff, 'status' => UserStatus::Invited])->whereIn('id', $ids)->orderBy('id')->get();
    }

    /**
     * @return Builder<User>
     */
    public static function activeStaff(): Builder
    {
        return User::query()->where('kind', AccountKind::Staff)->where('status', UserStatus::Active);
    }
}
