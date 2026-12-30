<?php

namespace App\Support\Meetings;

use App\Enums\PortalSystem;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\User;
use App\Support\Access;
use App\Support\Roles\RoleHolders;
use Illuminate\Database\Eloquent\Collection;

/** من يستقبل الاجتماعات، ومن يفتح صفحتها: كل مدير لأوقاته، ومدير النظام للجميع. */
class Hosts
{
    /**
     * من يحمل دور مدير المشروع أو ينوب عنه، ومن يدير مشروعًا، ومن بقي له موعد قادم ولو أُوقف حسابه.
     *
     * @return Collection<int, User>
     */
    public static function all(): Collection
    {
        return RoleHolders::granted(PortalSystem::Projects, 'project_manager')
            ->merge(array_filter([RoleHolders::backup(PortalSystem::Projects, 'project_manager')]))
            ->merge(RoleHolders::activeStaff()->whereIn('id', Project::whereNotNull('manager_id')->select('manager_id'))->get())
            ->merge(User::whereIn('id', Meeting::upcoming()->reorder()->select('manager_id'))->get())
            ->unique('id')->sortBy('id')->values();
    }

    /**
     * من يدير هذا المستخدم أوقاتهم، وهو أولهم إن كان منهم.
     *
     * @return Collection<int, User>
     */
    public static function managedBy(User $user): Collection
    {
        [$own, $others] = self::all()->partition(fn (User $host): bool => $host->is($user));

        return Access::isAdmin($user) ? $own->concat($others)->values() : $own->values();
    }
}
