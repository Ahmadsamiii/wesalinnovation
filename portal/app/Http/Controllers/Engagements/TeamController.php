<?php

namespace App\Http\Controllers\Engagements;

use App\Http\Controllers\Controller;
use App\Models\Engagement;
use App\Models\Project;
use App\Support\Contracts\Roster;
use App\Support\Engagements\EngagementAccess;
use App\Support\Engagements\EngagementCards;
use App\Support\ProjectAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** فريق المشروع: عقود مقدمي الخدمات فيه. لمدير المشروع وحده، ولا يعرف بها العميل. */
class TeamController extends Controller
{
    public function __invoke(Request $request, Project $project): View
    {
        $user = $request->user();
        abort_if(ProjectAccess::role($user, $project) === null, 404);
        abort_unless(ProjectAccess::manages($user, $project), 403);
        $roster = new Roster;
        $engagements = Engagement::where('project_id', $project->id)->with([...EngagementAccess::PEOPLE, 'notes'])->latest('id')->get();

        return view('engagements.team', [
            'project' => $project, 'user' => $user,
            'cards' => $engagements->map(fn (Engagement $engagement): array => EngagementCards::of($engagement, $user, $roster))->all(),
        ]);
    }
}
