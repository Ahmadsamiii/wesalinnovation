<?php

namespace App\Support\Roles;

use App\Enums\PortalSystem;
use App\Models\User;

/** اسم الدور في شاشات الإدارة، بصيغة صاحبه إن عُرف. */
class RoleName
{
    public static function of(string $role, ?User $holder = null): string
    {
        $look = $holder?->look() ?? 'm';

        // اسم دور التدريب في نظامه «مدير النظام»، فيلتبس هنا بمدير النظام كله.
        return $role === 'training_admin' ? __('admin.training_admin.'.$look) : __('portal.role.'.$role.'.'.$look);
    }

    /** الدور ونظامه في سطر واحد. */
    public static function full(string $role, string $system): string
    {
        return in_array(PortalSystem::from($system), [PortalSystem::Admin, PortalSystem::Management], true)
            ? self::of($role)
            : __('admin.role_in', ['role' => self::of($role), 'system' => __('portal.system.'.$system.'.name')]);
    }
}
