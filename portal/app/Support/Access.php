<?php

namespace App\Support;

use App\Enums\PortalSystem;
use App\Models\Department;
use App\Models\RoleAssignment;
use App\Models\User;

/** المرجع الوحيد لسؤال: ما الذي يراه هذا المستخدم ويفعله؟ */
class Access
{
    /**
     * أنظمة المستخدم وأدواره في كل منها، الأوسع أولًا.
     *
     * @return array<string, list<string>>
     */
    public static function rolesFor(User $user): array
    {
        // الحساب الخارجي ليس لموظف: لا نظام له من أنظمة وصال.
        if (! $user->isStaff()) {
            return [];
        }

        $granted = RoleAssignment::where('user_id', $user->id)->get()->groupBy(fn (RoleAssignment $row) => $row->system->value);
        $manages = Department::where('manager_id', $user->id)->exists();
        $systems = [];

        foreach (PortalSystem::cases() as $system) {
            $held = $granted->get($system->value)?->pluck('role')->all() ?? [];
            $roles = array_values(array_intersect($system->assignableRoles(), $held));

            if ($manages && $system->hasLineManagers()) {
                $roles[] = 'line_manager';
            }

            if ($system->baseRole() !== null) {
                $roles[] = $system->baseRole();
            }

            if ($roles !== []) {
                $systems[$system->value] = $roles;
            }
        }

        return $systems;
    }

    public static function has(User $user, PortalSystem $system, string $role): bool
    {
        return in_array($role, self::rolesFor($user)[$system->value] ?? [], true) || self::isAdmin($user);
    }

    /** مدير النظام يتحكم في كل شيء، ولا يملك هذه الصلاحية دور غيره. */
    public static function isAdmin(User $user): bool
    {
        return self::holds($user, PortalSystem::Admin, 'system_admin');
    }

    /** الدور ممنوح له باسمه، لا بصلاحية مدير النظام. به وحده يُوقَّع العقد. */
    public static function holds(User $user, PortalSystem $system, string $role): bool
    {
        return $user->isStaff() && $user->isActive()
            && RoleAssignment::where(['user_id' => $user->id, 'system' => $system, 'role' => $role])->exists();
    }
}
