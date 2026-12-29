<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** من يفتح المشروع: مديره من موظفي وصال، أو عضو من العميل لم يُوقف. */
class ProjectAccess
{
    public static function manages(User $user, Project $project): bool
    {
        return ! $user->isClient() && $project->manager_id === $user->id;
    }

    public static function views(User $user, Project $project): bool
    {
        return self::manages($user, $project)
            || $project->members()->where('user_id', $user->id)->whereNull('stopped_at')->exists();
    }

    /**
     * @return Builder<Project>
     */
    public static function visibleTo(User $user): Builder
    {
        return Project::query()->where(fn (Builder $query) => $query
            ->whereHas('members', fn (Builder $members) => $members->where('user_id', $user->id)->whereNull('stopped_at'))
            ->when(! $user->isClient(), fn (Builder $query) => $query->orWhere('manager_id', $user->id)));
    }
}
