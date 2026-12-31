<?php

namespace App\Http\Controllers\Projects;

use App\Enums\MemberRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Support\Projects\Members;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** حسابات العميل، وليس منها مقدمو الخدمات، فلهم صفحة فريق المشروع. يرى المدير الجميع ويوقف من ليس منهم، ويدعو المالك زملاءه للاطلاع. */
class ProjectPeopleController extends ProjectBaseController
{
    public function index(Request $request, Project $project): View
    {
        $role = $this->role($request, $project, 'manager', 'owner');
        $manages = $role === 'manager';

        return view('projects.people', [
            'user' => $request->user(), 'project' => $project, 'role' => $role, 'manages' => $manages,
            'members' => $project->members()->ofClient()->with('user')->orderBy('id')
                ->when(! $manages, fn ($query) => $query->where('invited_by', $request->user()->id))->get(),
            // بيانات المعتمِد لمدير المشروع وحده.
            'approvals' => $manages ? $project->approvals()->orderBy('id')->get() : collect(),
        ]);
    }

    public function invite(Request $request, Project $project): RedirectResponse
    {
        $this->role($request, $project, 'owner');
        $data = $this->contact($request);

        if (! Members::invite($project, $data['email'], $data['name'], $request->user())) {
            return redirect()->route('projects.people', $project)->with('error', __('projects.people.limit'));
        }

        return redirect()->route('projects.people', $project)->with('notice', __('projects.people.invited_done'));
    }

    public function owner(Request $request, Project $project): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        $data = $this->contact($request);

        if (! Members::own($project, $data['email'], ['name' => $data['name']], $request->user())) {
            return redirect()->route('projects.people', $project)->with('error', __('projects.people.cannot_admit'));
        }

        return redirect()->route('projects.people', $project)->with('notice', __('projects.people.admitted'));
    }

    /**
     * @return array{name: string, email: string}
     */
    private function contact(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', 'not_regex:/[\x00-\x1F<>]|:\/\//'],
            'email' => ['required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+\z/'],
        ], ['name.*' => __('projects.people.name_invalid'), 'email.*' => __('portal.login.email_invalid')]);
    }

    public function admit(Request $request, Project $project, int $approval): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        $record = $project->approvals()->where('outcome', '!=', 'approved')->findOrFail($approval);

        if (! Members::admit($project, $record, $request->user())) {
            return redirect()->route('projects.people', $project)->with('error', __('projects.people.cannot_admit'));
        }

        return redirect()->route('projects.people', $project)->with('notice', __('projects.people.admitted'));
    }

    public function restore(Request $request, Project $project, ProjectMember $member): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        abort_unless($member->project_id === $project->id && $member->role !== MemberRole::Team, 404);
        Members::restore($member, $request->user());

        return redirect()->route('projects.people', $project)->with('notice', __('projects.people.restored_done'));
    }

    public function stop(Request $request, Project $project, ProjectMember $member): RedirectResponse
    {
        $role = $this->role($request, $project, 'manager', 'owner');
        // المالك لا يوقف إلا من دعاه هو. ومقدم الخدمة ينتهي وصوله بإنهاء عقده، لا من هنا.
        abort_unless($member->project_id === $project->id && $member->role !== MemberRole::Team && ($role === 'manager' || $member->invited_by === $request->user()->id), 404);
        Members::stop($member, $request->user());

        return redirect()->route('projects.people', $project)->with('notice', __('projects.people.stopped_done'));
    }
}
