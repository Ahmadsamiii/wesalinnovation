<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Support\ProjectAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** صفحة المشروع لمالكه ومديره: الحالة والمسار والمطلوب. لا تعرض قيم المهام. */
class ProjectController extends Controller
{
    public function show(Request $request, Project $project): View
    {
        // 404 لا 403: لا يُعرف من الرد أن المشروع موجود.
        abort_unless(ProjectAccess::views($request->user(), $project), 404);

        $project->load(['client', 'phases', 'tasks', 'gates', 'deliverables', 'payments', 'needs', 'approvals']);

        return view('projects.show', [
            'user' => $request->user(),
            'project' => $project,
            'approval' => $project->approvals->whereNotNull('user_id')->sortBy('id')->first(),
            'manages' => ProjectAccess::manages($request->user(), $project),
        ]);
    }
}
