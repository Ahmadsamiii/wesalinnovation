<?php

namespace App\Support\Duties;

use App\Models\DutyRule;

/** قاعدة موعد الالتزام في جملة يقرؤها مدير النظام. */
final class DutyRuleText
{
    public static function due(DutyRule $rule): string
    {
        $base = match ($rule->due_kind) {
            'month_day' => $rule->anchor === 'payroll_day' ? __('duties.rule.due_month_anchor') : __('duties.rule.due_month_day', ['day' => $rule->due_day]),
            'year_anchor' => __('duties.rule.due_year_anchor', ['fact' => __('duties.fact.'.$rule->anchor)]),
            'event_days' => __('duties.rule.due_event_days'),
            default => __('duties.rule.due_none'),
        };

        $parts = array_filter([
            $rule->offset_months !== 0 ? __('duties.rule.offset_months_part', ['n' => sprintf('%+d', $rule->offset_months)]) : null,
            $rule->offset_days !== 0 ? __('duties.rule.offset_days_part', ['n' => sprintf('%+d', $rule->offset_days)]) : null,
        ]);

        return $rule->due_kind === 'event_days' || $parts === [] ? $base : $base.' ('.implode(__('duties.rule.and'), $parts).')';
    }

    /** مدة الحدث بالأيام: «خلال 15 يومًا من وقوعه»، أو لا مدة مسجلة. */
    public static function term(DutyRule $rule): string
    {
        $days = $rule->due_kind === 'event_days' ? $rule->offset_days + 30 * $rule->offset_months : 0;

        return $days > 0 ? __('duties.events.within', ['days' => $days]) : __('duties.events.no_term');
    }
}
