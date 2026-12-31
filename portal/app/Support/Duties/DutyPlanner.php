<?php

namespace App\Support\Duties;

use App\Enums\DutyFrequency;
use App\Models\DutyOccurrence;
use App\Models\DutyRule;
use App\Support\Projects\WorkingDays;
use Carbon\CarbonImmutable;

/**
 * يُنشئ مواعيد الالتزامات الشهرية والسنوية من بيانات الشركة ومن قواعدها. يعمل بعد كل حفظ للبيانات أو القواعد،
 * ومع التذكير اليومي. لا ينشئ شيئًا لقاعدة تنقصها بيانات، ولا يرجع إلى ما مضى، ولا يحذف موعدًا بدأ العمل فيه.
 */
final class DutyPlanner
{
    public static function sync(?CarbonImmutable $today = null): void
    {
        $today ??= WorkingDays::today();
        $until = $today->addMonths((int) config('duties.ahead_months'));
        $facts = DutyFacts::all();

        DutyRule::query()->whereIn('frequency', DutyFrequency::scheduled())->get()
            ->each(fn (DutyRule $rule) => self::plan($rule, DutyDates::applies($rule, $facts) ? DutyDates::between($rule, $facts, $today, $until) : [], $today));
    }

    /**
     * @param  array<string, CarbonImmutable>  $dates  الفترة وموعدها كما تُحسب الآن
     */
    private static function plan(DutyRule $rule, array $dates, CarbonImmutable $today): void
    {
        $known = $rule->occurrences()->whereNotNull('period')->get()->keyBy('period');

        foreach ($dates as $period => $due) {
            $found = $known->get($period);

            match (true) {
                $found === null => $rule->occurrences()->create(['period' => $period, 'due_on' => $due]),
                // موعد منجز يبقى كما أُنجز، وما بقي مفتوحًا يتبع البيانات الجديدة.
                ! $found->isDone() && $found->due_on?->toDateString() !== $due->toDateString() => $found->update(['due_on' => $due]),
                default => null,
            };
        }

        // ما لم يعد يُحسب ولم يبدأ العمل فيه ولم يحن موعده يُحذف، فلا يبقى موعد قديم بعد تصحيح البيانات.
        $known->reject(fn (DutyOccurrence $occurrence, string $period): bool => isset($dates[$period]))
            ->filter(fn (DutyOccurrence $occurrence): bool => $occurrence->due_on !== null && $occurrence->due_on >= $today && ! $occurrence->isTouched())
            ->each(fn (DutyOccurrence $occurrence) => $occurrence->delete());
    }
}
