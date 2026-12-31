<?php

namespace App\Support\Meetings;

use App\Models\Meeting;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;

/** اجتماع الانطلاق القادم كما يراه صاحب المشروع ومديره في رئيسيته: موعده وزر يفتحه. */
final class Upcoming
{
    /**
     * @return Collection<int, array{meeting: Meeting, url: ?string}>
     */
    public static function for(User $user, Project $project, ?string $role): Collection
    {
        $meeting = in_array($role, ['manager', 'owner'], true) && $project->offer_code !== null ? Meeting::current($project->offer_code, 'kickoff') : null;

        if ($meeting === null) {
            return collect();
        }

        $url = $role === 'owner'
            ? MeetingOffer::url($project->offer_code, 'kickoff')
            : (Hosts::managedBy($user)->contains('id', $meeting->manager_id) ? route('meetings.index', ['manager' => $meeting->manager_id]) : null);

        return collect([['meeting' => $meeting, 'url' => $url]]);
    }
}
