<?php

namespace App\Http\Controllers\Projects;

use App\Models\Project;
use App\Models\ProjectNeed;
use App\Models\ProjectPayment;
use App\Models\ProjectTask;
use App\Support\Projects\Notify;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** عمل مدير المشروع: مراحل المشروع، وحالات المهام، والمطلوب من العميل، والسداد. */
class WorkController extends ProjectBaseController
{
    /** الحالة التالية لما ينقله المدير بيده. ما عداها تنقله نقاط الاعتماد. */
    private const NEXT = ['awaiting_contract' => 'contract_signed', 'delivered' => 'support', 'support' => 'closed'];

    public function advance(Request $request, Project $project): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        $next = self::NEXT[$project->status] ?? null;
        abort_if($next === null, 409);

        $project->update(['status' => $next]);
        $project->events()->create(['user_id' => $request->user()->id, 'type' => $next]);

        return $this->done('projects.show', $project);
    }

    public function kickoff(Request $request, Project $project): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        abort_unless($project->status === 'contract_signed' || $project->status === 'in_progress', 409);
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];
        // بعد فتح أول نقطة اعتماد تُحسب المهل من الموعد، فلا يُغيَّر.
        abort_if($project->gates()->whereNotNull('opened_at')->exists(), 409);

        $project->update(['kickoff_date' => $date, 'status' => 'in_progress']);
        $project->events()->create(['user_id' => $request->user()->id, 'type' => 'kickoff_set', 'meta' => ['date' => $date]]);

        return $this->done('projects.show', $project);
    }

    public function task(Request $request, Project $project, ProjectTask $task): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        abort_unless($task->project_id === $project->id, 404);
        $status = $request->validate(['status' => ['required', 'in:todo,doing,done']])['status'];

        if ($status !== 'todo' && $this->locked($project, $task)) {
            return redirect()->route('projects.roadmap', $project)->with('error', __('projects.roadmap.locked'));
        }

        $task->update(['status' => $status]);

        return $this->done('projects.roadmap', $project);
    }

    public function need(Request $request, Project $project, ProjectNeed $need): RedirectResponse
    {
        $this->role($request, $project, 'manager', 'owner');
        abort_unless($need->project_id === $project->id, 404);

        if ($need->done_at === null) {
            $need->update(['done_at' => now()]);
            $project->events()->create(['user_id' => $request->user()->id, 'type' => 'need_done', 'meta' => ['need' => $need->id]]);

            if ($project->manager_id !== $request->user()->id) {
                Notify::manager($project, 'need_done', $need);
            }
        }

        return $this->done('projects.needs', $project);
    }

    public function paid(Request $request, Project $project, ProjectPayment $payment): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        abort_unless($payment->project_id === $project->id, 404);
        abort_unless($payment->status === 'due', 409);

        $payment->update(['status' => 'paid']);
        $project->events()->create(['user_id' => $request->user()->id, 'type' => 'payment_paid']);

        return $this->done('projects.files', $project);
    }

    /** لا تبدأ مرحلة قبل اعتماد ما يُقفل المراحل التي قبلها. */
    private function locked(Project $project, ProjectTask $task): bool
    {
        $position = $project->phases()->whereKey($task->project_phase_id)->value('position');

        return $project->gates()->where('phase_position', '<', $position)->where('status', '!=', 'approved')->exists();
    }

    private function done(string $route, Project $project): RedirectResponse
    {
        return redirect()->route($route, $project)->with('notice', __('projects.saved'));
    }
}
