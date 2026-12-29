<?php

namespace App\Http\Controllers\Projects;

use App\Models\Project;
use App\Support\Projects\Notify;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** تعليقات المهام والمخرجات. تعليق المدير داخلي ما لم يختر إظهاره للعميل. */
class CommentController extends ProjectBaseController
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $role = $this->role($request, $project, 'manager', 'owner');
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'deliverable' => ['required_without:task', 'integer'],
            'task' => ['required_without:deliverable', 'integer'],
        ], ['body.required' => __('projects.comments.required'), 'body.max' => __('projects.too_long')]);

        $deliverable = isset($data['deliverable']) ? $project->deliverables()->findOrFail($data['deliverable']) : null;
        $task = $deliverable === null ? $project->tasks()->findOrFail($data['task']) : null;
        $internal = $role === 'manager' && ! $request->boolean('visible');

        $project->comments()->create([
            'project_deliverable_id' => $deliverable?->id, 'project_task_id' => $task?->id,
            'user_id' => $request->user()->id, 'body' => $data['body'], 'internal' => $internal,
        ]);

        if (! $internal) {
            $role === 'manager'
                ? Notify::owners($project, 'comment', $deliverable ?? $task)
                : Notify::manager($project, 'comment', $deliverable ?? $task);
        }

        return redirect()->route($deliverable ? 'projects.deliverables' : 'projects.roadmap', $project)->with('notice', __('projects.saved'));
    }
}
