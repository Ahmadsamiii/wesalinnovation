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
        $today = WorkingDays::today();

        foreach (ProjectGate::where('status', 'open')->get() as $gate) {
            $project = Project::findOrFail($gate->project_id);
            $due = $gate->due_on->toDateString();

            if ($due < $today->toDateString()) {
                if (Gates::decide($gate, 'implicit', null)) {
                    Notify::decided($project, $gate->refresh(), 'implicit');
                }
            } elseif ($this->lastDayBefore($today, $due) && $gate->reminded_at === null) {
                $gate->update(['reminded_at' => now()]);
                Notify::owners($project, 'gate_reminder', $gate);
            }
        }

        // التنبيهات مؤجلة لما بعد الرد، وهنا لا رد ينتظر: تُرسل قبل انتهاء الأمر.
        app(DeferredCallbackCollection::class)->invoke();

        return self::SUCCESS;
    }

    /** اليوم يوم عمل، ويليه آخر يوم في المهلة. */
    private function lastDayBefore(CarbonImmutable $today, string $due): bool
    {
        return $today->toDateString() < $due
            && WorkingDays::count($today, $today) === 1
            && WorkingDays::add($today, 1)->toDateString() >= $due;
    }
}
