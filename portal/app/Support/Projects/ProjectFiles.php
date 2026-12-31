<?php

namespace App\Support\Projects;

use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\ProjectFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** ملفات المشروع: خارج مجلد الموقع، ولا تُنزَّل إلا من مسار يتحقق من العضوية. */
class ProjectFiles
{
    public const CATEGORIES = ['contract', 'offer', 'invoice', 'report', 'minutes'];

    /**
     * @return list<string>
     */
    public static function rules(): array
    {
        $types = 'pdf,doc,docx,xls,xlsx,ppt,pptx,png,jpg,jpeg,zip';

        return ['required', 'file', 'max:20480', 'mimes:'.$types, 'extensions:'.$types];
    }

    /**
     * @param  array{category: string, project_deliverable_id?: int, project_need_id?: int}  $attributes
     */
    public static function store(Project $project, UploadedFile $upload, array $attributes, User $by): ProjectFile
    {
        // الاسم للعرض وحده. الملف يُحفظ باسم عشوائي بلا امتداد.
        $path = Storage::disk('local')->putFileAs('projects/'.$project->id, $upload, Str::random(40));
        throw_if($path === false, RuntimeException::class, 'File write failed.');

        // قفل المشروع حتى لا يأخذ رفعان متزامنان رقم النسخة نفسه.
        Project::whereKey($project->id)->lockForUpdate()->sole();
        $previous = isset($attributes['project_deliverable_id'])
            ? $project->files()->where('project_deliverable_id', $attributes['project_deliverable_id'])->max('version')
            : 0;
        $file = $project->files()->create($attributes + [
            'uploaded_by' => $by->id,
            'version' => (int) $previous + 1,
            'original_name' => Str::limit(preg_replace('/[\x00-\x1F\x7F"\/\\\\]+/u', ' ', $upload->getClientOriginalName()) ?? 'file', 200, ''),
            'path' => $path,
            'size' => $upload->getSize(),
        ]);
        $project->events()->create(['user_id' => $by->id, 'type' => 'file_uploaded', 'meta' => ['file' => $file->id]]);

        return $file;
    }

    /** مقدم الخدمة يقرأ ملفات العمل وحدها: المخرجات، والمطلوب من الجهة. ولا يقرأ عقدًا ولا عرضًا ولا فاتورة. */
    public static function readable(ProjectFile $file, string $role): bool
    {
        return $role !== 'team' || in_array($file->category, ['deliverable', 'need'], true);
    }

    /** لا نسخة جديدة لمخرج تم اعتماده، ولا لمخرج ينتظر قرار العميل الآن. */
    public static function accepts(ProjectDeliverable $deliverable): bool
    {
        return ! in_array($deliverable->status, ['approved', 'review'], true);
    }
}
