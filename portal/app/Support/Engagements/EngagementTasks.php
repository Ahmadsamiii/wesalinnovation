<?php

namespace App\Support\Engagements;

use App\Models\Engagement;
use App\Models\User;
use App\Support\Contracts\Roster;
use App\Support\Roles\RoleTitles;
use Illuminate\Support\Collection;

/** عقود الخدمات التي تنتظر هذا المستخدم بعينه، بشكل Contracts\Tasks نفسه، فتُعرض معها في الصفحة الرئيسية. */
class EngagementTasks
{
    /**
     * @return Collection<int, array{engagement_id: int, project_id: int, title: string, project: string, step: string, since: string, url: string, action: string}>
     */
    public static function for(User $user): Collection
    {
        $roster = new Roster;

        return Engagement::whereIn('step', EngagementAccess::OPEN)->orderBy('step_since')
            // مقدم الخدمة لا يُسأل له إلا عن عقوده.
            ->when(! $user->isStaff(), fn ($query) => $query->where(['step' => 'person', 'user_id' => $user->id]))
            ->with(EngagementAccess::PEOPLE)->get()->filter(fn (Engagement $engagement): bool => self::awaits($engagement, $user, $roster))
            ->map(fn (Engagement $engagement): array => [
                'engagement_id' => $engagement->id,
                'project_id' => $engagement->project_id,
                'title' => RoleTitles::fit(__('engagements.server.task.'.self::key($engagement)), $engagement->project->manager),
                'project' => EngagementFacts::place($engagement, $user),
                'step' => EngagementFacts::waiting($engagement),
                'since' => EngagementFacts::date($engagement->step_since),
                'url' => route('engagements.show', $engagement->id),
                'action' => __('engagements.server.task_action.'.self::key($engagement)),
            ])->values();
    }

    public static function awaits(Engagement $engagement, User $user, Roster $roster = new Roster): bool
    {
        return EngagementAccess::waiting($engagement, $roster)->contains('id', $user->id);
    }

    private static function key(Engagement $engagement): string
    {
        return $engagement->isReturned() ? 'returned' : $engagement->step;
    }
}
