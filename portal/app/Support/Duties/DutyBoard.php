<?php

namespace App\Support\Duties;

use App\Enums\DutyFrequency;
use App\Models\DutyOccurrence;
use App\Models\DutyRule;
use App\Models\User;
use App\Support\Projects\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** ما تعرضه شاشات الالتزامات لهذا القارئ: بمواعيد، وعند حدوث أمر، ومستمرة، والتقويم، والسجل. */
final class DutyBoard
{
    /**
     * @return Builder<DutyOccurrence>
     */
    private static function occurrences(User $user, DutyFilter $filter): Builder
    {
        return DutyAccess::scope(DutyOccurrence::query(), $user)->with('rule')->whereHas('rule', fn (Builder $rules): Builder => $rules->where('active', true)
            ->when($filter->kind, fn (Builder $rules) => $rules->where('kind', $filter->kind?->value)));
    }

    /**
     * المواعيد المحسوبة، مرتبة بموعدها. الأصل أن تُعرض غير المنجزة، ومن اختار «منجز» رأى المنجزة.
     *
     * @return Collection<int, DutyOccurrence>
     */
    public static function dated(User $user, DutyFilter $filter, CarbonImmutable $today): Collection
    {
        return self::occurrences($user, $filter)->whereHas('rule', fn (Builder $rules): Builder => $rules->whereIn('frequency', DutyFrequency::scheduled()))
            ->orderBy('due_on')->orderBy('id')->get()
            ->filter(fn (DutyOccurrence $occurrence): bool => $filter->state === 'all' ? ! $occurrence->isDone() : $occurrence->state($today) === $filter->state);
    }

    /**
     * عدد المواعيد في كل حالة، لأزرار الترشيح. بنوع الترشيح الحالي لا بحالته.
     *
     * @return array<string, int>
     */
    public static function counts(User $user, DutyFilter $filter, CarbonImmutable $today): array
    {
        $all = self::occurrences($user, $filter)->whereHas('rule', fn (Builder $rules): Builder => $rules->whereIn('frequency', DutyFrequency::scheduled()))->get();
        $by = $all->countBy(fn (DutyOccurrence $occurrence): string => $occurrence->state($today));

        return ['all' => $all->count() - $by->get('done', 0)] + array_combine(DutyFilter::STATES, array_map(fn (string $state): int => $by->get($state, 0), DutyFilter::STATES));
    }

    /**
     * القواعد التي تسري على القارئ من نوع معين: عند حدوث أمر أو مستمرة. وفيها مواعيدها غير المنجزة.
     *
     * @return Collection<int, DutyRule>
     */
    public static function rules(User $user, DutyFilter $filter, DutyFrequency $frequency): Collection
    {
        $facts = DutyFacts::all();

        return DutyRule::query()->where('active', true)->where('frequency', $frequency->value)
            ->whereIn('owner', array_map(fn ($owner): string => $owner->value, DutyAccess::owners($user)))
            ->when($filter->kind, fn (Builder $rules) => $rules->where('kind', $filter->kind?->value))
            ->with(['occurrences' => fn ($occurrences) => $occurrences->whereNull('done_at')->orderBy('due_on')->orderBy('id')])
            ->orderBy('position')->orderBy('id')->get()
            ->filter(fn (DutyRule $rule): bool => DutyDates::applies($rule, $facts))->values();
    }

    /**
     * اثنا عشر شهرًا من هذا الشهر، لكل شهر مواعيده.
     *
     * @return array<string, Collection<int, DutyOccurrence>>
     */
    public static function calendar(User $user, CarbonImmutable $today): array
    {
        $from = $today->startOfMonth();
        $found = DutyAccess::scope(DutyOccurrence::query(), $user)->with('rule')->whereHas('rule', fn (Builder $rules): Builder => $rules->where('active', true))
            ->whereBetween('due_on', [$from->toDateString(), $from->addMonths(12)->subDay()->toDateString()])->orderBy('due_on')->orderBy('id')->get()
            ->groupBy(fn (DutyOccurrence $occurrence): string => (string) $occurrence->due_on?->format('Y-m'));

        return collect(range(0, 11))->mapWithKeys(fn (int $plus): array => [$from->addMonths($plus)->format('Y-m') => $found->get($from->addMonths($plus)->format('Y-m'), collect())])->all();
    }

    /**
     * @return Paginator<int, DutyOccurrence>
     */
    public static function archive(User $user): Paginator
    {
        return DutyAccess::scope(DutyOccurrence::query(), $user)->with(['rule', 'doneBy'])->withCount('proofs')->whereNotNull('done_at')
            ->orderByDesc('done_at')->orderByDesc('id')->simplePaginate(30);
    }

    public static function today(): CarbonImmutable
    {
        return WorkingDays::today();
    }
}
