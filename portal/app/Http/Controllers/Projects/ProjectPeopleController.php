<?php

namespace App\Http\Controllers\Projects;

use App\Enums\AuditAction;
use App\Enums\LinkPurpose;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectEvent;
use App\Models\ProjectMember;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\Audit;
use App\Support\ProjectAccess;
use App\Support\SignIn;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** أعضاء المشروع من العميل، ويوقف مديره من ليس منهم. */
class ProjectPeopleController extends Controller
{
    public function index(Request $request, Project $project): View
    {
        abort_unless(ProjectAccess::manages($request->user(), $project), 404);

        return view('projects.people', [
            'user' => $request->user(),
            'project' => $project,
            'members' => $project->members()->with('user')->get(),
            'approvals' => $project->approvals()->orderBy('id')->get(),
        ]);
    }

    public function stop(Request $request, Project $project, ProjectMember $member): RedirectResponse
    {
        abort_unless(ProjectAccess::manages($request->user(), $project) && $member->project_id === $project->id, 404);

        if ($member->stopped_at === null) {
            DB::transaction(fn () => $this->end($member, $request->user()));
        }

        return redirect()->route('projects.people', $project)->with('notice', __('projects.people.stopped_done'));
    }

    /** يخرج من المشروع. وحساب العميل الذي لا مشروع آخر له يُوقف وتنتهي جلساته فورًا. */
    private function end(ProjectMember $member, User $by): void
    {
        $member->update(['stopped_at' => now()]);
        $person = $member->user;
        ProjectEvent::create([
            'project_id' => $member->project_id,
            'user_id' => $by->id, 'type' => 'member_stopped', 'meta' => ['member' => $person->id],
        ]);
        Audit::record(AuditAction::OwnerStopped, $person, meta: ['project' => $member->project_id, 'by' => $by->id]);

        if (! $person->isClient() || ProjectMember::where('user_id', $person->id)->whereNull('stopped_at')->exists()) {
            return;
        }

        $person->forceFill(['status' => UserStatus::Suspended])->save();
        AccountLinks::revoke($person, LinkPurpose::Invite);
        AccountLinks::revoke($person, LinkPurpose::Reset);
        SignIn::endAllSessions($person);
    }
}
