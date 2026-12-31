<?php

namespace App\Support\Projects;

use App\Models\Project;
use App\Models\ProjectEvent;
use Illuminate\Database\Eloquent\Collection;

/** أرقام النظرة العامة: نسبة الإنجاز، والمرحلة الحالية، ويوم العمل، وما ينتظر القرار، وآخر التحديثات. */
class Overview
{
    /** ما يظهر للعميل من سجل المشروع. ما عداه داخلي. */
    public const PUBLIC_EVENTS = [
        'approved', 'contract_details_sent', 'contract_shared', 'contract_client_approved', 'contract_client_signed', 'contract_signed', 'kickoff_set', 'file_uploaded', 'gate_opened', 'gate_approved',
        'gate_changes', 'gate_implicit', 'need_done', 'payment_paid', 'delivered', 'support', 'closed',
    ];

    /** ما يظهر منه لمقدم الخدمة: سير العمل وحده، بلا عرض ولا عقد ولا سداد، ولا ملف قد يكون فاتورة. */
    public const TEAM_EVENTS = [
        'kickoff_set', 'gate_opened', 'gate_approved', 'gate_changes', 'gate_implicit', 'need_done', 'delivered', 'support', 'closed',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function of(Project $project, string $role): array
    {
        $tasks = $project->tasks()->get();
        $phases = $project->phases()->orderBy('position')->get();
        $unfinished = $tasks->where('status', '!=', 'done')->pluck('project_phase_id')->flip();

        return [
            'progress' => $tasks->isEmpty() ? 0 : (int) floor($tasks->where('status', 'done')->count() * 100 / $tasks->count()),
            'phase' => $phases->first(fn ($phase): bool => $unfinished->has($phase->id)),
            'day' => self::day($project),
            'waiting' => $project->gates()->where('status', 'open')->orderBy('due_on')->get(),
            'updates' => self::updates($project, $role === 'team' ? self::TEAM_EVENTS : self::PUBLIC_EVENTS),
        ];
    }

    /**
     * ما سُجّل توقيعه بالخطأ ثم تُراجع عنه لا يُعرض توقيعًا.
     *
     * @param  list<string>  $shown
     * @return Collection<int, ProjectEvent>
     */
    private static function updates(Project $project, array $shown): Collection
    {
        $undone = (int) $project->events()->where('type', 'contract_manual_undone')->max('id');

        return $project->events()->whereIn('type', $shown)
            ->where(fn ($query) => $query->where('type', '!=', 'contract_signed')->orWhere('id', '>', $undone))
            ->orderByDesc('id')->limit(8)->get();
    }

    /** يوم العمل من الانطلاق، ولا يبدأ العد قبل اجتماعه. */
    private static function day(Project $project): ?int
    {
        $today = WorkingDays::today();

        if ($project->kickoff_date === null || $project->kickoff_date->toDateString() > $today->toDateString()) {
            return null;
        }

        return min(WorkingDays::count($project->kickoff_date, $today), $project->duration_days);
    }
}
