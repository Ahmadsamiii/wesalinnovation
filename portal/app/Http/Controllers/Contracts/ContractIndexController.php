<?php

namespace App\Http\Controllers\Contracts;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\ContractFacts;
use App\Support\Contracts\Roster;
use App\Support\Contracts\Tasks;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** قائمة العقود للشؤون القانونية والمدير التنفيذي ومدير النظام. */
class ContractIndexController extends Controller
{
    private const REQUESTS = ['request', 'drafting'];

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless(ContractAccess::staff($user), 404);
        $tab = $request->query('tab') === 'all' ? 'all' : 'requests';
        $roster = new Roster;
        $contracts = Contract::with(['project.client', ...ContractAccess::PEOPLE])
            ->when($tab === 'requests', fn ($query) => $query->whereIn('step', self::REQUESTS))
            ->orderByDesc('step_since')->get();

        return view('contracts.index', [
            'user' => $user, 'tab' => $tab,
            'counts' => ['requests' => Contract::whereIn('step', self::REQUESTS)->count(), 'all' => Contract::count()],
            'rows' => $contracts->map(fn (Contract $contract): array => [
                'project' => $contract->project->displayName(), 'client' => $contract->project->client->text('name'),
                'step' => __('contracts.server.waiting.'.$contract->step), 'since' => ContractFacts::date($contract->step_since),
                'waiting' => ! $contract->isDone() && Tasks::awaits($contract, $user, $roster), 'url' => route('contract.show', $contract->project_id),
            ])->all(),
        ]);
    }
}
