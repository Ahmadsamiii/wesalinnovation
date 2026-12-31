<?php

namespace App\Support\Duties;

use App\Enums\DutyOwner;
use App\Models\DutyOccurrence;
use App\Models\DutyRule;
use App\Models\RoleAssignment;
use App\Models\RoleBackup;
use App\Models\User;
use App\Support\Access;
use App\Support\Roles\RoleHolders;
use Illuminate\Database\Eloquent\Builder;

/**
 * من يرى الالتزامات ومن يعمل عليها. مدير النظام والمدير التنفيذي يريان كلها، وغيرهما يرى ما يتولاه دوره.
 * العميل ومقدم الخدمة وغير المفعّل لا يرون شيئًا، ولا يُعرف لهم وجود هذه الشاشات.
 */
final class DutyAccess
{
    /** @return list<DutyOwner> */
    public static function owners(User $user): array
    {
        if (! $user->isStaff() || ! $user->isActive()) {
            return [];
        }

        $acting = self::acting($user);

        return Access::isAdmin($user) || isset($acting[DutyOwner::Ceo->value])
            ? DutyOwner::cases()
            : array_values(array_filter(DutyOwner::cases(), fn (DutyOwner $owner): bool => isset($acting[$owner->value])));
    }

    /**
     * المسؤولون الذين يقوم المستخدم بأدوارهم الآن، بمفاتيح قيمهم. صاحب الدور المفعّل، أو البديل إن شغر الدور.
     *
     * @return array<string, true>
     */
    public static function acting(User $user): array
    {
        if (! $user->isStaff() || ! $user->isActive()) {
            return [];
        }

        $held = RoleAssignment::where('user_id', $user->id)->get()->map(fn (RoleAssignment $row): string => $row->system->value.'.'.$row->role)->all();
        $backup = RoleBackup::where('user_id', $user->id)->get()
            ->filter(fn (RoleBackup $row): bool => RoleHolders::isVacant($row->system, $row->role))
            ->map(fn (RoleBackup $row): string => $row->system->value.'.'.$row->role)->all();
        $mine = array_flip([...$held, ...$backup]);

        return array_fill_keys(array_map(fn (DutyOwner $owner): string => $owner->value, array_filter(
            DutyOwner::cases(),
            fn (DutyOwner $owner): bool => array_any($owner->roles(), fn (array $role): bool => isset($mine[$role[0]->value.'.'.$role[1]])),
        )), true);
    }

    public static function allows(User $user): bool
    {
        return self::owners($user) !== [];
    }

    public static function canWork(User $user, DutyRule $rule): bool
    {
        return in_array($rule->owner, self::owners($user), true);
    }

    /**
     * @param  Builder<DutyOccurrence>  $query
     * @return Builder<DutyOccurrence>
     */
    public static function scope(Builder $query, User $user): Builder
    {
        return $query->whereHas('rule', fn (Builder $rules): Builder => $rules->whereIn('owner', array_map(fn (DutyOwner $owner): string => $owner->value, self::owners($user))));
    }
}
