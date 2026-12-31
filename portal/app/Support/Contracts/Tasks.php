<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\User;
use App\Support\Roles\RoleTitles;
use Illuminate\Support\Collection;

/** العقود التي تنتظر هذا المستخدم بعينه، لصفحة البوابة وصفحة المشروع. */
class Tasks
{
    /**
     * @return Collection<int, array{contract_id: int, project_id: int, title: string, project: string, step: string, since: string, url: string, action: string}>
     */
    public static function for(User $user): Collection
    {
        $roster = new Roster;

        return Contract::where('step', '!=', 'done')->orderBy('step_since')
            // الحساب الخارجي لا تُفحص له إلا المشاريع التي يمثّل عميلها.
            ->when(! $user->isStaff(), fn ($query) => $query->whereHas('project.members', fn ($members) => $members->ofClient()
                ->where('user_id', $user->id)->whereNull('stopped_at')))
            ->with(ContractAccess::PEOPLE)->get()->filter(fn (Contract $contract): bool => self::awaits($contract, $user, $roster))->map(fn (Contract $contract): array => [
                'contract_id' => $contract->id,
                'project_id' => $contract->project_id,
                'title' => RoleTitles::fit(__('contracts.server.task.'.$contract->step), $contract->project->manager),
                'project' => $contract->project->displayName(),
                'step' => ContractFacts::waiting($contract),
                'since' => ContractFacts::date($contract->step_since),
                'url' => route('contract.show', $contract->project_id),
                'action' => __('contracts.server.task_action.'.$contract->step),
            ])->values();
    }

    public static function awaits(Contract $contract, User $user, Roster $roster = new Roster): bool
    {
        return ContractAccess::waiting($contract, $roster)->contains('id', $user->id);
    }
}
