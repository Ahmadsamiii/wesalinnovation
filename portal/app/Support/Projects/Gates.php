<?php

namespace App\Support\Projects;

use App\Enums\UserStatus;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\ProjectGate;
use App\Models\User;
use App\Support\Templates\Switches;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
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

        if ($project->kickoff_date->toDateString() > WorkingDays::today()->toDateString()) {
            return 'before_kickoff';
        }

        // الصمت لا يُحتسب موافقة على من لا يستطيع الرد.
        if (self::owners($project)->isEmpty()) {
            return 'no_owner';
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
                'status' => 'open', 'opened_at' => now(), 'decided_at' => null, 'reminded_at' => null, 'last_reminded_at' => null,
                'notified_at' => null, 'notified_to' => null, 'notice_pending' => false,
                'due_on' => self::window(),
            ]);
            self::deliverables($project, $gate)->each->update(['status' => 'review']);
            $project->update(['status' => 'awaiting_approval']);
            self::log($project, 'gate_opened', $by, ['gate' => $gate->code]);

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

            // قرار واحد لكل فتح: الثاني لا يغير شيئًا. والضمني لا يقع إلا بعد مهلة كاملة لمن أُبلغ.
            if ($gate->status !== 'open' || ($decision === 'implicit' && ! self::expired($project, $gate))) {
                return false;
            }

            $status = $decision === 'changes' ? 'changes' : 'approved';
            $gate->update(['status' => $status, 'decided_at' => now(), 'notice_pending' => $decision === 'implicit']);
            self::deliverables($project, $gate)->each->update(['status' => $status]);
            self::settle($project, $gate);
            self::log($project, 'gate_'.($decision === 'implicit' ? 'implicit' : $status), $by, ['gate' => $gate->code, 'note' => $note]);

            return true;
        });
    }

    /**
     * مالكو المشروع القادرون على الرد: حساب مفعّل وعضوية قائمة.
     *
     * @return SupportCollection<int, User>
     */
    public static function owners(Project $project): SupportCollection
    {
        return $project->members()->where('role', 'owner')->whereNull('stopped_at')->with('user')->get()
            ->pluck('user')->filter(fn (User $user): bool => $user->status === UserStatus::Active)->values();
    }

    /** يرسل تنبيه الفتح، ومن وصوله تبدأ المهلة. وما لم يصل تبقى المهلة كاملة. */
    public static function announce(Project $project, ProjectGate $gate): void
    {
        // الموعد في الرسالة هو الموعد الذي يُحفظ بعد وصولها.
        $gate->due_on = self::window();
        // ما أُوقف بريده وإشعاره معًا من «قوالب الرسائل» لا يصل إلى أحد، فلا تبدأ به مهلة.
        $reached = Switches::reaches('project.gate_opened') ? Notify::now($project, 'gate_opened', $gate) : [];

        if ($reached === []) {
            self::hold($gate);

            return;
        }

        $gate->update(['notified_at' => now(), 'notified_to' => $reached, 'due_on' => self::window(), 'reminded_at' => null, 'last_reminded_at' => null]);
    }

    /** هل بين المالكين القادرين على الرد الآن من وصله تنبيه الفتح؟ */
    public static function informed(Project $project, ProjectGate $gate): bool
    {
        return $gate->notified_at !== null
            && self::owners($project)->pluck('id')->intersect($gate->notified_to ?? [])->isNotEmpty();
    }

    /** لا مالك يرد أو لم يصل التنبيه: تبدأ المهلة من جديد حين يصل. */
    public static function hold(ProjectGate $gate): void
    {
        $gate->update(['due_on' => self::window(), 'notified_at' => null, 'notified_to' => null, 'reminded_at' => null, 'last_reminded_at' => null]);
    }

    /** بعد تسجيل إجازة أو حذفها تُعاد مهل النقاط المفتوحة. */
    public static function reschedule(): void
    {
        foreach (ProjectGate::where('status', 'open')->whereNotNull('notified_at')->get() as $gate) {
            $sent = CarbonImmutable::parse($gate->notified_at->timezone('Asia/Riyadh')->toDateString());
            $due = WorkingDays::add($sent, self::REPLY_DAYS)->toDateString();

            // الموعد الجديد له تذكيراه، ومن غير تغيير لا يُعاد تذكير.
            if ($due !== $gate->due_on->toDateString()) {
                $gate->update(['due_on' => $due, 'reminded_at' => null, 'last_reminded_at' => null]);
            }
        }
    }

    private static function window(): string
    {
        return WorkingDays::add(WorkingDays::today(), self::REPLY_DAYS)->toDateString();
    }

    private static function expired(Project $project, ProjectGate $gate): bool
    {
        return $gate->due_on->toDateString() < WorkingDays::today()->toDateString() && self::informed($project, $gate);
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

    /**
     * @param  array<string, ?string>  $meta
     */
    private static function log(Project $project, string $type, ?User $by, array $meta): void
    {
        $project->events()->create(['user_id' => $by?->id, 'type' => $type, 'meta' => array_filter($meta)]);
    }
}
