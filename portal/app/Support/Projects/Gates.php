<?php

namespace App\Support\Projects;

use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\ProjectGate;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** نقاط الاعتماد: يفتحها مدير المشروع، ويقرر فيها مالكه، وتُعتمد ضمنًا بانقضاء المهلة. */
class Gates
{
    public const REPLY_DAYS = 3;

    /** سبب تعذّر الفتح، أو لا شيء إن كان يُفتح. */
    public static function blocker(Project $project, ProjectGate $gate): ?string
    {
        if (! in_array($gate->status, ['pending', 'changes'], true)) {
            return 'not_openable';
        }

        if ($project->kickoff_date === null) {
            return 'no_kickoff';
        }

        if ($project->gates()->where('working_day', '<', $gate->working_day)->where('status', '!=', 'approved')->exists()) {
            return 'earlier_gate';
        }

        $items = self::deliverables($project, $gate);

        if ($items->contains(fn ($item): bool => $item->status === 'pending')) {
            return 'deliverables_missing';
        }

        // بعد طلب التعديل لا تُفتح النقطة حتى تُرفع نسخة أحدث من القرار.
        $revised = $gate->status !== 'changes' || $items->isEmpty() || $project->files()
            ->whereIn('project_deliverable_id', $items->modelKeys())->where('created_at', '>', $gate->decided_at)->exists();

        return $revised ? null : 'no_new_version';
    }

    public static function open(Project $project, ProjectGate $gate, User $by): bool
    {
        return DB::transaction(function () use ($project, $gate, $by): bool {
            $gate = self::locked($gate);

            if (self::blocker($project, $gate) !== null) {
                return false;
            }

            $gate->update([
                'status' => 'open', 'opened_at' => now(), 'decided_at' => null, 'reminded_at' => null,
                'due_on' => WorkingDays::add(WorkingDays::today(), self::REPLY_DAYS)->toDateString(),
            ]);
            self::deliverables($project, $gate)->each->update(['status' => 'review']);
            $project->update(['status' => 'awaiting_approval']);
            self::log($project, $gate, 'gate_opened', $by);

            return true;
        });
    }

    /**
     * @param  'approved'|'changes'|'implicit'  $decision
     */
    public static function decide(ProjectGate $gate, string $decision, ?User $by, ?string $note = null): bool
    {
        return DB::transaction(function () use ($gate, $decision, $by, $note): bool {
            $gate = self::locked($gate);
            $project = Project::whereKey($gate->project_id)->lockForUpdate()->sole();

            // قرار واحد لكل فتح: الثاني لا يغير شيئًا.
            if ($gate->status !== 'open') {
                return false;
            }

            $status = $decision === 'changes' ? 'changes' : 'approved';
            $gate->update(['status' => $status, 'decided_at' => now()]);
            self::deliverables($project, $gate)->each->update(['status' => $status]);
            self::settle($project, $gate);
            self::log($project, $gate, 'gate_'.($decision === 'implicit' ? 'implicit' : $status), $by, $note);

            return true;
        });
    }

    /** أثر القرار على حالة المشروع ودفعاته. */
    private static function settle(Project $project, ProjectGate $gate): void
    {
        $approved = $gate->status === 'approved';

        if ($approved) {
            $project->payments()->where('gate_code', $gate->code)->where('status', 'not_due')->update(['status' => 'due']);
        }

        $last = $project->gates()->orderByDesc('working_day')->value('id') === $gate->id;
        $open = $project->gates()->where('status', 'open')->exists();
        $project->update(['status' => match (true) {
            $approved && $last => 'delivered',
            $open => 'awaiting_approval',
            default => 'in_progress',
        }]);
    }

    /**
     * @return Collection<int, ProjectDeliverable>
     */
    public static function deliverables(Project $project, ProjectGate $gate): Collection
    {
        $phase = $gate->phase_position === null ? null
            : $project->phases()->where('position', $gate->phase_position)->value('id');

        return $project->deliverables()->where('project_phase_id', $phase)->get();
    }

    private static function locked(ProjectGate $gate): ProjectGate
    {
        return ProjectGate::whereKey($gate->id)->lockForUpdate()->sole();
    }

    private static function log(Project $project, ProjectGate $gate, string $type, ?User $by, ?string $note = null): void
    {
        $project->events()->create([
            'user_id' => $by?->id, 'type' => $type,
            'meta' => array_filter(['gate' => $gate->code, 'note' => $note]),
        ]);
    }
}
