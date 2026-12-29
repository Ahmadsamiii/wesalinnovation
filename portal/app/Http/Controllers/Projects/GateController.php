<?php

namespace App\Http\Controllers\Projects;

use App\Models\Project;
use App\Models\ProjectGate;
use App\Support\Projects\Gates;
use App\Support\Projects\Notify;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** يفتح مدير المشروع نقطة الاعتماد، ويعتمدها مالك المشروع أو يطلب تعديلها. */
class GateController extends ProjectBaseController
{
    public function open(Request $request, Project $project, ProjectGate $gate): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        abort_unless($gate->project_id === $project->id, 404);

        if (! Gates::open($project, $gate, $request->user())) {
            return $this->back($project, 'error', 'projects.approvals.cannot_open');
        }

        defer(fn () => Gates::announce($project, $gate->refresh()), always: true);

        return $this->back($project, 'notice', 'projects.approvals.opened_done');
    }

    public function decide(Request $request, Project $project, ProjectGate $gate): RedirectResponse
    {
        $this->role($request, $project, 'owner');
        abort_unless($gate->project_id === $project->id, 404);
        $data = $request->validate([
            'decision' => ['required', 'in:approved,changes'],
            'note' => ['nullable', 'required_if:decision,changes', 'string', 'max:2000'],
        ], ['note.required_if' => __('projects.approvals.note_required'), 'note.max' => __('projects.too_long')]);

        if (! Gates::decide($gate, $data['decision'], $request->user(), $data['note'] ?? null)) {
            return $this->back($project, 'error', 'projects.approvals.already');
        }

        Notify::decided($project->refresh(), $gate->refresh(), $data['decision']);

        return $this->back($project, 'notice', 'projects.approvals.'.$data['decision'].'_done');
    }

    private function back(Project $project, string $flash, string $message): RedirectResponse
    {
        return redirect()->route('projects.approvals', $project)->with($flash, __($message));
    }
}
