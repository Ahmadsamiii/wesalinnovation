<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\User;
use App\Support\ProjectAccess;
use App\Support\Roles\RoleTitles;

/** «الخطوة التالية» في صفحة المسار: من ينتظره العقد، أو زر لمن ينتظره هو. */
class NextStep
{
    /**
     * @return array{text: string, url?: string, label?: string, icon?: string}|null
     */
    public static function of(Contract $contract, User $user, bool $internal): ?array
    {
        if ($contract->isDone()) {
            return self::done($contract, $user);
        }

        if (ContractAccess::canAct($user, $contract)) {
            return [
                'text' => RoleTitles::fit(__('contracts.server.task.'.$contract->step), $contract->project->manager), 'url' => route('contract.show', $contract->project_id),
                'label' => __('contracts.server.task_action.'.$contract->step), 'icon' => 'doc',
            ];
        }

        if (! $internal) {
            $step = in_array($contract->step, ContractAccess::INTERNAL, true) ? 'preparation' : $contract->step;

            // البريد عن المسودة يصل مالك المشروع، فلا يُقال لغيره إنه سيصله.
            $step = $step === 'preparation' && ProjectAccess::role($user, $contract->project) !== 'owner' ? 'preparation_member' : $step;

            return ['text' => RoleTitles::fit(__('contracts.server.next.client.'.$step), $contract->project->manager)];
        }

        if (Signing::blocked($contract)) {
            return ['text' => __('contracts.server.next.blocked')];
        }

        $people = ContractAccess::waiting($contract)->map(fn (User $person): string => $person->displayName())->implode(__('contracts.server.place.separator'));

        return ['text' => __('contracts.server.next.'.($people === '' ? 'nobody' : 'staff'), [
            'step' => ContractFacts::waiting($contract), 'people' => $people, 'date' => ContractFacts::date($contract->step_since),
        ])];
    }

    /**
     * @return array{text: string, url?: string, label?: string, icon?: string}
     */
    private static function done(Contract $contract, User $user): array
    {
        if ($contract->project->kickoff_date !== null) {
            return ['text' => __('contracts.server.next.done')];
        }

        $next = ['text' => __('contracts.server.next.kickoff')];

        return ProjectAccess::manages($user, $contract->project) ? $next + [
            'url' => route('projects.show', $contract->project_id), 'label' => __('contracts.server.next.kickoff_open'), 'icon' => 'cal',
        ] : $next;
    }
}
