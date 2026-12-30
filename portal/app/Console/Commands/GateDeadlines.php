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
#[Description('يذكّر بمهلة الرد قبل آخر يوم بيوم عمل وفي صباح آخر يوم، ويعتمد ضمنًا ما انقضت مهلته')]
class GateDeadlines extends Command
{
    /** لا يصل تذكير قبل هذه الساعة بتوقيت الرياض. */
    private const MORNING = 9;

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
        } elseif (now('Asia/Riyadh')->hour >= self::MORNING) {
            $this->remind($project, $gate);
        }
    }

    /** كل تذكير مرة واحدة: في يوم العمل الذي قبل آخر يوم، ثم في آخر يوم. وما لم يصل يُعاد بعد ساعة. */
    private function remind(Project $project, ProjectGate $gate): void
    {
        $today = WorkingDays::today();
        $due = $gate->due_on->toDateString();
        [$key, $column] = match (true) {
            $today->toDateString() === $due => ['gate_last', 'last_reminded_at'],
            $this->lastDayBefore($today, $due) => ['gate_reminder', 'reminded_at'],
            default => [null, null],
        };

        if ($key !== null && $gate->{$column} === null && Notify::now($project, $key, $gate)) {
            $gate->update([$column => now()]);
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
