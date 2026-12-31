<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** من يفتح المشروع: مديره من موظفي وصال، ومدير النظام في كل مشروع، أو عضو من العميل لم يُوقف، أو مقدم الخدمة في مدة عقده. */
class ProjectAccess
{
    public static function manages(User $user, Project $project): bool
    {
        return $user->isStaff() && ($project->manager_id === $user->id || Access::isAdmin($user));
    }

    public static function views(User $user, Project $project): bool
    {
        return self::role($user, $project) !== null;
    }

    /** «manager» أو «owner» أو «viewer» أو «team»، أو لا شيء لمن لا يصل. تُقرأ في كل طلب، فينتهي الوصول بانتهاء المدة. */
    public static function role(User $user, Project $project): ?string
    {
        if (self::manages($user, $project)) {
            return 'manager';
        }

        return $project->members()->openTo($user)->first()?->role->value;
    }

    /**
     * @return Builder<Project>
     */
    public static function visibleTo(User $user): Builder
    {
        if (Access::isAdmin($user)) {
            return Project::query();
        }

        return Project::query()->where(fn (Builder $query) => $query
            ->whereHas('members', fn (Builder $members) => $members->openTo($user))
            ->when($user->isStaff(), fn (Builder $query) => $query->orWhere('manager_id', $user->id)));
    }
}
