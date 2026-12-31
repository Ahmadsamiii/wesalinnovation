<?php

namespace App\Support\Engagements;

use App\Models\Engagement;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\User;
use App\Support\ProjectAccess;
use App\Support\Readable;
use Illuminate\Support\Collection;

/** صفحة النموذج: حقوله كما حُفظت أو كما كُتبت قبل خطأ، ومهام الخطة للاختيار، وما بقي قبل الإرسال. */
class EngagementForm
{
    /**
     * @return array<string, mixed>
     */
    public static function data(Project $project, User $user, ?Engagement $engagement = null): array
    {
        $old = session()->getOldInput();
        $retry = isset($old['party']);
        $fields = $retry ? EngagementInput::typed($old, $project) : EngagementInput::form($project, $engagement);

        return [
            'project' => $project, 'user' => $user, 'engagement' => $engagement, 'role' => ProjectAccess::role($user, $project),
            'fields' => $fields, 'retry' => $retry, 'total' => self::total($fields['payments']),
            'phases' => self::phases($project, $fields['tasks']), 'proposals' => EngagementDefaults::proposals($project),
            // بعد خطأ في حقل تكفي رسالته. الناقص يُحسب مما حُفظ.
            'missing' => $engagement === null || $retry ? null : EngagementInput::missing($engagement),
            'returned' => $engagement?->isReturned() ? $engagement->notes()->where('kind', 'return')->latest('id')->first()?->body : null,
        ];
    }

    /**
     * مهام الخطة في مراحلها، بالاسم والوصف وحدهما. مبالغ المشروع لا تظهر في عقد الخدمات.
     *
     * @param  list<int>  $chosen
     * @return Collection<int, array{name: string, tasks: list<array{id: int, name: string, about: ?string, on: bool}>, on: int}>
     */
    private static function phases(Project $project, array $chosen): Collection
    {
        $tasks = $project->tasks()->orderBy('code')->get()->groupBy('project_phase_id');

        return $project->phases()->orderBy('position')->get()->map(function ($phase) use ($tasks, $chosen): array {
            $own = $tasks->get($phase->id, collect())->map(fn (ProjectTask $task): array => [
                'id' => $task->id, 'name' => Readable::text($task->text('name')) ?? $task->code,
                'about' => Readable::text($task->text('description')), 'on' => in_array($task->id, $chosen, true),
            ])->values()->all();

            return ['name' => $phase->text('name'), 'tasks' => $own, 'on' => count(array_filter(array_column($own, 'on')))];
        })->filter(fn (array $phase): bool => $phase['tasks'] !== [])->values()->toBase();
    }

    /**
     * مجموع الدفعات كما يُعرض أول فتح الصفحة. مبلغ كُتب خطأ لا يُحسب.
     *
     * @param  list<array{amount: string}>  $payments
     */
    private static function total(array $payments): string
    {
        $sum = array_sum(array_map(fn (array $row): float => preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $row['amount']) === 1 ? (float) $row['amount'] : 0.0, $payments));

        return number_format($sum, fmod($sum, 1.0) === 0.0 ? 0 : 2);
    }
}
