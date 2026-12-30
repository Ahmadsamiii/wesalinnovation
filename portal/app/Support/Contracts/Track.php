<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\ProjectEvent;
use App\Support\Roles\RoleTitles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** مسار العقد: ست خطوات للعميل، وتسع للشركة. */
class Track
{
    /** خطوات العقد التي تجمعها كل خطوة في مسار العميل. */
    private const CLIENT = [
        'offer' => [], 'details' => ['details'], 'preparation' => ['request', 'drafting', 'pm_review', 'ceo_approval'],
        'review' => ['client_review'], 'signing' => ['client_sign', 'ceo_sign'], 'start' => ['done'],
    ];

    /** الحدث الذي يُنهي كل خطوة. */
    private const FINISHED = [
        'details' => ['details_sent'], 'request' => ['requested'], 'drafting' => ['draft_sent'],
        'pm_review' => ['pm_approved'], 'ceo_approval' => ['ceo_approved', 'ceo_skipped'], 'client_review' => ['client_approved'],
        'client_sign' => ['client_signed'], 'ceo_sign' => ['company_signed'], 'done' => ['company_signed', 'manual'],
    ];

    /**
     * @return array{steps: list<array{label: string, state: 'done'|'now'|'next', date: ?string}>}
     */
    public static function of(Contract $contract, bool $internal): array
    {
        $events = $contract->project->events()->where('type', 'like', 'contract_%')->orderBy('id')->get();
        $at = array_search($contract->step, Flow::STEPS, true);
        $steps = [];

        foreach ($internal ? array_combine(Flow::STEPS, array_map(fn (string $step): array => [$step], Flow::STEPS)) : self::CLIENT as $key => $covers) {
            $indexes = array_map(fn (string $step): int => array_search($step, Flow::STEPS, true), $covers);
            $state = match (true) {
                $covers === [] || max($indexes) < $at => 'done',
                in_array($at, $indexes, true) => $internal && $contract->isDone() ? 'done' : self::current($contract),
                default => 'next',
            };
            $steps[] = [
                'label' => RoleTitles::fit(__('contracts.server.track.'.($internal ? 'staff.' : 'client.').$key), $contract->project->manager), 'state' => $state,
                'date' => $state === 'done' ? self::date($contract, $events, $covers) : null,
            ];
        }

        return ['steps' => $steps];
    }

    /** خطوة «بدء المشروع» تكتمل بتحديد موعد الانطلاق. */
    private static function current(Contract $contract): string
    {
        return $contract->isDone() && $contract->project->kickoff_date !== null ? 'done' : 'now';
    }

    /**
     * @param  Collection<int, ProjectEvent>  $events
     * @param  list<string>  $covers
     */
    private static function date(Contract $contract, Collection $events, array $covers): ?string
    {
        if ($covers === []) {
            $approved = $contract->project->approvals()->orderBy('id')->value('approved_at');

            return $approved === null ? null : self::short($approved);
        }

        $types = array_map(fn (string $type): string => 'contract_'.$type, self::FINISHED[end($covers)]);
        $event = $covers === ['done'] && $contract->project->kickoff_date !== null
            ? null : $events->whereIn('type', $types)->last();

        return $event === null ? null : self::short($event->created_at);
    }

    private static function short(mixed $date): string
    {
        return Carbon::parse($date)->timezone('Asia/Riyadh')->locale(app()->getLocale())->isoFormat('D MMMM');
    }
}
