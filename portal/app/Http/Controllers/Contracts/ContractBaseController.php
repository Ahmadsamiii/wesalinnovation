<?php

namespace App\Http\Controllers\Contracts;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Project;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\ContractFacts;
use App\Support\Contracts\Track;
use App\Support\ProjectAccess;
use App\Support\Roles\RoleTitles;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class ContractBaseController extends Controller
{
    /**
     * عقد المشروع لمن له صفة فيه. من لا صفة له يُجاب 404 فلا يعرف بوجوده.
     *
     * @param  string  ...$allowed  الصفات التي لها هذا الفعل، وغيرها يُجاب 403
     */
    protected function contract(Request $request, Project $project, string ...$allowed): Contract
    {
        // المشاريع التي وُقّعت عقودها خارج البوابة لا عقد لها هنا.
        abort_if($project->contract === null && $project->status !== 'awaiting_contract', 404);
        $contract = $project->contract ?? Contract::of($project);
        $capacities = ContractAccess::capacities($request->user(), $contract);
        abort_if($capacities === [], 404);
        abort_if($allowed !== [] && array_intersect($allowed, $capacities) === [], 403);

        return $contract;
    }

    /** الخطوة التي رآها المستخدم على الشاشة. */
    protected function seen(Request $request): ?string
    {
        $step = $request->input('step');

        return is_string($step) ? $step : null;
    }

    protected function internal(User $user, Contract $contract): bool
    {
        return ContractAccess::isInternal(ContractAccess::capacities($user, $contract));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function page(string $view, string $title, Contract $contract, array $data = []): View
    {
        /** @var User $user */
        $user = request()->user();
        $internal = $this->internal($user, $contract);
        $hidden = ! $internal && in_array($contract->step, ContractAccess::INTERNAL, true);

        return view('contracts.'.$view, $data + [
            'user' => $user, 'project' => $contract->project, 'contract' => $contract,
            'role' => ProjectAccess::role($user, $contract->project),
            'capacities' => ContractAccess::capacities($user, $contract),
            'track' => Track::of($contract, $internal), 'canAct' => ContractAccess::canAct($user, $contract),
            'title' => __('contracts.server.title.'.$title),
            'tag' => RoleTitles::fit(__('contracts.server.tag.'.($hidden ? 'preparation' : $contract->step)), $contract->project->manager),
            'summary' => ContractFacts::summary($contract),
        ]);
    }

    protected function toContract(Contract $contract, string $notice): RedirectResponse
    {
        return redirect()->route('contract.show', $contract->project_id)->with('notice', __('contracts.server.notice.'.$notice));
    }
}
