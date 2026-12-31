<?php

namespace App\Http\Controllers\Projects;

use App\Models\Project;
use App\Models\ProjectFile;
use App\Support\Projects\Notify;
use App\Support\Projects\ProjectFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** رفع ملفات المشروع وتنزيلها. */
class FileController extends ProjectBaseController
{
    public function deliverable(Request $request, Project $project, int $deliverable): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        $item = $project->deliverables()->findOrFail($deliverable);
        $request->validate(['file' => ProjectFiles::rules()], $this->messages());

        // يُقفل المخرج أثناء الرفع، فلا تُفتح نقطته على ملف لم يره المالك.
        $stored = DB::transaction(function () use ($request, $project, $item): bool {
            $item = $project->deliverables()->lockForUpdate()->findOrFail($item->id);

            if (! ProjectFiles::accepts($item)) {
                return false;
            }

            ProjectFiles::store($project, $request->file('file'), ['category' => 'deliverable', 'project_deliverable_id' => $item->id], $request->user());
            $item->update(['status' => 'ready']);

            return true;
        });

        if (! $stored) {
            return redirect()->route('projects.deliverables', $project)->with('error', __('projects.deliverables.locked'));
        }

        Notify::owners($project, 'deliverable', $item);

        return $this->done('projects.deliverables', $project);
    }

    public function need(Request $request, Project $project, int $need): RedirectResponse
    {
        $this->role($request, $project, 'manager', 'owner');
        $item = $project->needs()->findOrFail($need);
        $request->validate(['file' => ProjectFiles::rules()], $this->messages());
        DB::transaction(fn () => ProjectFiles::store($project, $request->file('file'), ['category' => 'need', 'project_need_id' => $item->id], $request->user()));

        return $this->done('projects.needs', $project);
    }

    public function document(Request $request, Project $project): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        $category = $request->validate([
            'category' => ['required', 'in:'.implode(',', ProjectFiles::CATEGORIES)],
            'file' => ProjectFiles::rules(),
        ], $this->messages())['category'];
        DB::transaction(fn () => ProjectFiles::store($project, $request->file('file'), ['category' => $category], $request->user()));

        if ($category === 'invoice') {
            Notify::owners($project, 'invoice');
        }

        return $this->done('projects.files', $project);
    }

    public function download(Request $request, Project $project, ProjectFile $file): StreamedResponse
    {
        $role = $this->role($request, $project);
        abort_unless($file->project_id === $project->id, 404);
        abort_unless(ProjectFiles::readable($file, $role), 403);
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->original_name);
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return ['file.required' => __('projects.upload.required'), 'file.*' => __('projects.upload.invalid')];
    }

    private function done(string $route, Project $project): RedirectResponse
    {
        return redirect()->route($route, $project)->with('notice', __('projects.upload.done'));
    }
}
