<?php

namespace App\Support\Engagements;

use App\Models\Project;
use App\Models\ProjectTask;
use Illuminate\Support\Arr;

/**
 * ما يقترحه النموذج لعقد جديد من خدمات تطوير البرمجيات: نصوص عامة من ملف اللغة، ومدة المشروع.
 * والاقتراح للتنفيذ وحده، أو له وللتشغيل والدعم بعده.
 */
class EngagementDefaults
{
    /** مدة التنفيذ التي قُدّرت عليها مواعيد المخرجات في الإعدادات. */
    public const PLANNED_DAYS = 30;

    /** ما يُقترح نصه، فيتبع لغة العقد. */
    private const WORDED = ['service', 'given', 'excluded', 'deliverables', 'payments', 'terms', 'datakinds', 'datasubjects', 'aitools'];

    /** مرحلة أو مهمة دعم في خطة المشروع. الخطة نصوص حرة لا نوع فيها، فتُعرف من اسمها. */
    private const SUPPORT = '/دعم|صيانة|support|maintenance/iu';

    private const LAUNCH = '/إطلاق|نشر|launch|release/iu';

    /**
     * @param  int|null  $months  مدة الدعم. لا شيء: التنفيذ وحده
     * @return array<string, mixed>
     */
    public static function of(Project $project, string $locale, ?int $months = null, ?int $days = null): array
    {
        $days ??= $project->duration_days ?: (int) config('engagements.days');
        $lines = __('engagements.server.defaults', [], $locale);
        $kind = $months === null ? 'delivery' : 'support';

        return [
            'party' => 'person', 'locale' => $locale, 'name' => '', 'name_en' => '', 'id_number' => '', 'id_checked' => null,
            'address' => '', 'phone' => '', 'email' => '', 'rep_name' => '', 'rep_title' => '',
            'service' => $lines['service'], 'tasks' => array_values(array_diff($project->tasks()->orderBy('id')->pluck('id')->all(), $months === null ? self::supportTasks($project) : [])),
            'services' => [], 'given' => $lines['given'], 'excluded' => $lines['excluded'][$kind],
            'deliverables' => self::deliverables($lines, $days, $months !== null),
            'payments' => $months === null ? self::shared($lines) : self::quarterly($lines, $months),
            'starts_on' => null, 'days' => $days, 'support_months' => $months, 'terms' => self::terms($locale, $months !== null),
            'datakinds' => $lines['datakinds'], 'datasubjects' => $lines['datasubjects'], 'aitools' => $lines['aitools'], 'special' => [],
        ];
    }

    /**
     * ما بقي على اقتراحه بلغة أخرى يُنقل إلى لغة العقد المختارة، فلا يبقى نص عربي في عقد
     * بالإنجليزية لأن اللغة تغيرت بعد فتح النموذج. وما كتبه المستخدم لا يتغير.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function translated(array $input, Project $project): array
    {
        $words = [];

        foreach ([null, $input['support_months'] ?? (int) config('engagements.support_months')] as $months) {
            [$old, $new] = array_map(
                fn (string $locale): array => Arr::dot(Arr::only(self::of($project, $locale, $months, $input['days']), self::WORDED)),
                [$input['locale'] === 'en' ? 'ar' : 'en', $input['locale']],
            );

            foreach ($old as $place => $text) {
                is_string($text) && isset($new[$place]) && $words[$text] = $new[$place];
            }
        }

        $proposed = Arr::only($input, self::WORDED);
        array_walk_recursive($proposed, function (mixed &$value) use ($words): void {
            $value = is_string($value) ? $words[$value] ?? $value : $value;
        });

        return array_replace($input, $proposed);
    }

    /**
     * ما يحتاجه النموذج في المتصفح ليبدّل الاقتراح فور تغيير اللغة أو المدة أو شمول الدعم.
     *
     * @return array<string, mixed>
     */
    public static function proposals(Project $project): array
    {
        $locales = array_combine(EngagementInput::LOCALES, EngagementInput::LOCALES);

        return [
            'lines' => array_map(fn (string $locale): array => __('engagements.server.defaults', [], $locale), $locales),
            'terms' => array_map(fn (string $locale): array => ['delivery' => self::terms($locale, false), 'support' => self::terms($locale, true)], $locales),
            'days' => config('engagements.deliverable_days'), 'planned' => self::PLANNED_DAYS, 'shares' => config('engagements.shares'),
            'months' => (int) config('engagements.support_months'), 'support_tasks' => self::supportTasks($project),
        ];
    }

    /** @return array<string, string> */
    private static function terms(string $locale, bool $support): array
    {
        return array_replace(config('engagements.terms.'.$locale), $support ? [] : config('engagements.delivery_terms.'.$locale));
    }

    /**
     * مهام الدعم في خطة المشروع. مرحلة تجمع الإطلاق والدعم لا تُستبعد كلها، بل ما سُمّي منها بالدعم.
     *
     * @return list<int>
     */
    private static function supportTasks(Project $project): array
    {
        $phases = $project->phases()->get(['id', 'name'])
            ->filter(fn ($phase): bool => preg_match(self::SUPPORT, $phase->name) === 1 && preg_match(self::LAUNCH, $phase->name) !== 1)->pluck('id');

        return $project->tasks()->orderBy('id')->get()
            ->filter(fn (ProjectTask $task): bool => $phases->contains($task->project_phase_id) || preg_match(self::SUPPORT, $task->name) === 1)
            ->map(fn (ProjectTask $task): int => $task->id)->values()->all();
    }

    /**
     * تقرير التشغيل والدعم آخر المخرجات، ولا يدخل عقد التنفيذ وحده.
     *
     * @param  array<string, mixed>  $lines
     * @return list<array{name: string, due: string, criteria: string}>
     */
    private static function deliverables(array $lines, int $days, bool $support): array
    {
        $on = array_map(fn (int $day): int => max(1, (int) round($day * $days / self::PLANNED_DAYS)), config('engagements.deliverable_days'));
        $rows = $support ? $lines['deliverables'] : array_slice($lines['deliverables'], 0, count($on));

        return array_map(fn (array $row, int $index): array => [
            'name' => $row['name'], 'due' => $row['due'] ?? strtr($lines['due_day'], [':day' => $on[$index]]), 'criteria' => $row['criteria'],
        ], $rows, array_keys($rows));
    }

    /**
     * دفعات التنفيذ وحده. مبالغها من قيمة العقد بالنسب المقترحة.
     *
     * @param  array<string, mixed>  $lines
     * @return list<array{name: string, amount: null, due: string}>
     */
    private static function shared(array $lines): array
    {
        return array_map(fn (array $row): array => ['name' => $row['name'], 'amount' => null, 'due' => $row['due']], $lines['delivery_payments']);
    }

    /**
     * دفعة للتنفيذ، ثم دفعة لكل 3 أشهر من الدعم. المبالغ يكتبها مدير المشروع.
     *
     * @param  array<string, mixed>  $lines
     * @return list<array{name: string, amount: null, due: string}>
     */
    private static function quarterly(array $lines, int $months): array
    {
        $payments = [['name' => $lines['first_payment']['name'], 'amount' => null, 'due' => $lines['first_payment']['due']]];

        for ($quarter = 1; $quarter <= (int) ceil($months / 3); $quarter++) {
            $words = [':payment' => $lines['ordinals'][$quarter] ?? $quarter + 1, ':quarter' => lcfirst((string) ($lines['ordinals'][$quarter - 1] ?? $quarter))];
            $payments[] = ['name' => strtr($lines['support_payment']['name'], $words), 'amount' => null, 'due' => strtr($lines['support_payment']['due'], $words)];
        }

        return $payments;
    }
}
