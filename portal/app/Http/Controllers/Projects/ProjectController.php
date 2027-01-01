<?php

namespace App\Http\Controllers\Projects;

use App\Models\Project;
use App\Support\Meetings\MeetingOffer;
use App\Support\Projects\Gates;
use App\Support\Projects\Overview;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * شاشات المشروع الست. يراها المالك والمطّلع ومدير المشروع، ولا تعرض قيم المهام ولا التعليقات الداخلية للعميل.
 * ومقدم الخدمة يرى أربعًا منها: النظرة العامة ومسار المشروع والمخرجات والمطلوب، بلا مبالغ ولا تعليقات.
 */
class ProjectController extends ProjectBaseController
{
    /** الاعتمادات والوثائق فيها ما بين الشركة والعميل، فلا يفتحها مقدم الخدمة. */
    private const PARTIES = ['manager', 'owner', 'viewer'];

    public function show(Request $request, Project $project): View
    {
        return $this->page('overview', $request, $project, Overview::of($project, $this->role($request, $project)));
    }

    /** رابط اجتماع الانطلاق من البريد: يسجّل الدخول أولًا، ثم تُفتح صفحة الموعد. */
    public function meeting(Request $request, Project $project): RedirectResponse
    {
        $this->role($request, $project, 'owner', 'viewer', 'manager');

        return redirect()->to($project->offer_code !== null && MeetingOffer::kickoff($project->offer_code) !== null
            ? MeetingOffer::url($project->offer_code, 'kickoff') : route('projects.show', $project));
    }

    public function roadmap(Request $request, Project $project): View
    {
        $project->load(['phases', 'tasks', 'gates']);

        return $this->page('roadmap', $request, $project, ['comments' => $this->comments($request, $project, 'project_task_id')]);
    }

    public function deliverables(Request $request, Project $project): View
    {
        $project->load(['phases', 'deliverables']);

        return $this->page('deliverables', $request, $project, [
            'files' => $project->files()->whereNotNull('project_deliverable_id')->orderByDesc('version')->get()->groupBy('project_deliverable_id'),
            'comments' => $this->comments($request, $project, 'project_deliverable_id'),
        ]);
    }

    public function approvals(Request $request, Project $project): View
    {
        $role = $this->role($request, $project, ...self::PARTIES);
        $gates = $project->gates()->orderBy('working_day')->get();

        return $this->page('approvals', $request, $project, [
            'gates' => $gates,
            'attached' => $gates->mapWithKeys(fn ($gate): array => [$gate->id => Gates::deliverables($project, $gate)]),
            'blockers' => $role === 'manager' ? $gates->mapWithKeys(fn ($gate): array => [$gate->id => Gates::blocker($project, $gate)]) : collect(),
            'history' => $project->events()->whereIn('type', ['gate_opened', 'gate_approved', 'gate_changes', 'gate_implicit'])
                ->orderByDesc('id')->with('user')->get(),
        ]);
    }

    public function needs(Request $request, Project $project): View
    {
        return $this->page('needs', $request, $project, [
            'needs' => $project->needs()->orderBy('position')->get(),
            'files' => $project->files()->whereNotNull('project_need_id')->orderBy('id')->get()->groupBy('project_need_id'),
        ]);
    }

    public function files(Request $request, Project $project): View
    {
        $this->role($request, $project, ...self::PARTIES);

        return $this->page('files', $request, $project, [
            'files' => $project->files()->whereNull('project_deliverable_id')->whereNull('project_need_id')->orderByDesc('id')->get()->groupBy('category'),
            'payments' => $project->payments()->get(),
            'approval' => $project->approvals()->orderBy('id')->first(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function page(string $view, Request $request, Project $project, array $data): View
    {
        $role = $this->role($request, $project);

        return view('projects.'.$view, $data + [
            'user' => $request->user(), 'project' => $project, 'role' => $role, 'manages' => $role === 'manager',
        ]);
    }

    /** التعليقات الداخلية لا تُقرأ أصلًا لغير مدير المشروع، ولا يُقرأ لمقدم الخدمة ما بين الشركة والعميل. */
    private function comments(Request $request, Project $project, string $column): mixed
    {
        $role = $this->role($request, $project);
        $manages = $role === 'manager';

        if ($role === 'team') {
            return collect();
        }

        return $project->comments()->whereNotNull($column)
            ->when(! $manages, fn ($query) => $query->where('internal', false))
            ->with('user')->orderBy('id')->get()->groupBy($column);
    }
}
