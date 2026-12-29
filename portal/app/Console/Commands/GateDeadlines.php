<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Models\ProjectGate;
use App\Support\Projects\Gates;
use App\Support\Projects\Notify;
use App\Support\Projects\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Defer\DeferredCallbackCollection;

#[Signature('portal:gates')]
#[Description('ينبّه قبل انتهاء مهلة الرد بيوم عمل، ويعتمد ضمنًا ما انقضت مهلته')]
class GateDeadlines extends Command
{
    public function handle(): int
    {
        foreach (ProjectGate::where('status', 'open')->get() as $gate) {
            $this->follow(Project::findOrFail($gate->project_id), $gate);
        }

        // تنبيه الاعتماد الضمني يُعاد حتى يصل.
        foreach (ProjectGate::where('notice_pending', true)->get() as $gate) {
            if (Notify::now(Project::findOrFail($gate->project_id), 'gate_implicit', $gate)) {
                $gate->update(['notice_pending' => false]);
            }
        }

        // التنبيهات مؤجلة لما بعد الرد، وهنا لا رد ينتظر: تُرسل قبل انتهاء الأمر.
        app(DeferredCallbackCollection::class)->invoke();

        return self::SUCCESS;
    }

    private function follow(Project $project, ProjectGate $gate): void
    {
        $today = WorkingDays::today();
        $due = $gate->due_on->toDateString();

        if (Gates::owners($project)->isEmpty()) {
            Gates::hold($gate);
        } elseif (! Gates::informed($project, $gate)) {
            // لم يصل التنبيه، أو تغيّر المالكون ولم يبق ممن وصلهم أحد: يُرسل وتبدأ المهلة.
            Gates::announce($project, $gate);
        } elseif ($due < $today->toDateString()) {
            if (Gates::decide($gate, 'implicit', null)) {
                Notify::decided($project, $gate->refresh(), 'implicit');
            }
        } elseif ($gate->reminded_at === null && $this->lastDayBefore($today, $due) && Notify::now($project, 'gate_reminder', $gate)) {
            $gate->update(['reminded_at' => now()]);
        }
    }

    /** اليوم يوم عمل، ويليه آخر يوم في المهلة. */
    private function lastDayBefore(CarbonImmutable $today, string $due): bool
    {
        return $today->toDateString() < $due
            && WorkingDays::count($today, $today) === 1
            && WorkingDays::add($today, 1)->toDateString() >= $due;
    }
}
