<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** من يفتح المشروع: مديره من موظفي وصال، ومدير النظام في كل مشروع، أو عضو من العميل لم يُوقف. */
class ProjectAccess
{
    public static function manages(User $user, Project $project): bool
    {
        return ! $user->isClient() && ($project->manager_id === $user->id || Access::isAdmin($user));
    }

    public static function views(User $user, Project $project): bool
    {
        return self::role($user, $project) !== null;
    }

    /** «manager» أو «owner» أو «viewer»، أو لا شيء لمن لا يصل. */
    public static function role(User $user, Project $project): ?string
    {
        if (self::manages($user, $project)) {
            return 'manager';
        }

        return $project->members()->where('user_id', $user->id)->whereNull('stopped_at')->first()?->role->value;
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
            ->whereHas('members', fn (Builder $members) => $members->where('user_id', $user->id)->whereNull('stopped_at'))
            ->when(! $user->isClient(), fn (Builder $query) => $query->orWhere('manager_id', $user->id)));
    }
}
