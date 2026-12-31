<?php

namespace App\Support\Duties;

use App\Models\DutyRule;
use Carbon\CarbonImmutable;

/**
 * مواعيد القاعدة من بيانات الشركة. لا يُحسب موعد ما لم تكتمل بيانات قاعدته، ولا قاعدة موعد تعني ألا شيء.
 * شهرية: يوم من الشهر التالي للفترة (أو يوم من بيان الشركة). سنوية: تاريخ من بيان الشركة في كل سنة، مع فرق أشهر وأيام.
 */
final class DutyDates
{
    /**
     * @param  array<string, string>  $facts
     * @return array<string, CarbonImmutable> الفترة وتاريخ استحقاقها، فيما بين التاريخين شاملًا
     */
    public static function between(DutyRule $rule, array $facts, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dates = match ($rule->due_kind) {
            'month_day' => self::monthly($rule, $facts, $from, $to),
            'year_anchor' => self::yearly($rule, $facts, $from, $to),
            default => [],
        };

        return array_filter($dates, fn (CarbonImmutable $due): bool => $due >= $from && $due <= $to);
    }

    /** يسري الالتزام: لا شرط له، أو شرطه «نعم». ما لم يُجب عنه لا يسري. */
    public static function applies(DutyRule $rule, array $facts): bool
    {
        return $rule->active && ($rule->needs === null || ($facts[$rule->needs] ?? null) === 'yes');
    }

    /**
     * ما ينقص من بيانات الشركة ليُحسب موعد القاعدة.
     *
     * @param  array<string, string>  $facts
     * @return list<string>
     */
    public static function missing(DutyRule $rule, array $facts): array
    {
        return array_values(array_filter([$rule->needs, $rule->due_kind === null || $rule->anchor === null ? null : $rule->anchor], fn (?string $key): bool => $key !== null && ! isset($facts[$key])));
    }

    /**
     * @param  array<string, string>  $facts
     * @return array<string, CarbonImmutable>
     */
    private static function monthly(DutyRule $rule, array $facts, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $day = $rule->anchor === null ? $rule->due_day : (int) ($facts[$rule->anchor] ?? 0);

        if ($day === null || $day < 1) {
            return [];
        }

        $dates = [];
        $first = $from->subMonths(2 + max(0, 1 + $rule->offset_months))->startOfMonth();

        for ($month = $first; $month <= $to; $month = $month->addMonth()) {
            $due = $month->addMonthsNoOverflow(1 + $rule->offset_months);
            $dates[$month->format('Y-m')] = $due->day(min($day, $due->daysInMonth))->addDays($rule->offset_days);
        }

        return $dates;
    }

    /**
     * @param  array<string, string>  $facts
     * @return array<string, CarbonImmutable>
     */
    private static function yearly(DutyRule $rule, array $facts, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $anchor = DutyFacts::date($rule->anchor === null ? null : ($facts[$rule->anchor] ?? null));

        if ($anchor === null) {
            return [];
        }

        $dates = [];

        for ($year = $from->year - 2; $year <= $to->year; $year++) {
            $day = CarbonImmutable::create($year, $anchor->month, 1)->startOfDay();
            $dates[(string) $year] = $day->day(min($anchor->day, $day->daysInMonth))->addMonthsNoOverflow($rule->offset_months)->addDays($rule->offset_days);
        }

        return $dates;
    }

    /** موعد حدث وقع في يوم معين، أو فارغ إن لم تكن للقاعدة مدة. */
    public static function forEvent(DutyRule $rule, CarbonImmutable $happened): ?CarbonImmutable
    {
        return $rule->due_kind === 'event_days' ? $happened->addMonthsNoOverflow($rule->offset_months)->addDays($rule->offset_days) : null;
    }
}
