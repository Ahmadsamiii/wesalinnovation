<?php

namespace App\Support\Engagements;

use App\Models\Engagement;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** مسودة العقد عند مدير المشروع: تُحفظ ناقصة، ومعها الإثبات النظامي خارج مجلد الموقع. */
class EngagementDrafts
{
    /**
     * @param  array<string, mixed>  $input  ما يعيده EngagementInput::read
     */
    public static function create(Project $project, User $by, array $input, ?UploadedFile $proof = null): Engagement
    {
        return self::withProof($project, $proof, function (array $stored) use ($project, $by, $input): Engagement {
            $input = self::confirmed($input, $by);
            $engagement = Engagement::create(['project_id' => $project->id, 'created_by' => $by->id, 'step_since' => now()] + $stored + EngagementInput::columns($input));
            EngagementLog::write($engagement, 'created', $by);

            return $engagement;
        });
    }

    /**
     * @param  array<string, mixed>  $input  ما يعيده EngagementInput::read
     * @param  array{step?: ?string, version?: int|string|null, proof?: ?UploadedFile}  $sent  ما رآه المستخدم على الشاشة، والملف إن اختاره
     */
    public static function update(Engagement $engagement, User $by, array $input, array $sent = []): Engagement
    {
        return self::withProof($engagement->project, $sent['proof'] ?? null, fn (array $stored): Engagement => EngagementFlow::run($engagement, ['draft'], $sent,
            function (Engagement $locked) use ($by, $input, $stored): void {
                EngagementFlow::mustAct($by, $locked, 'edit');
                // المسار من الصف المقفل: حفظان متزامنان يستبدل كل منهما ما قبله، فلا يبقى ملف بلا عقد.
                $old = $locked->proof_path;
                self::write($locked, $stored + EngagementInput::columns(self::confirmed($input, $by, $locked->input)));
                $old === null || $old === $locked->proof_path || DB::afterCommit(fn () => Storage::disk('local')->delete($old));
            }));
    }

    /**
     * تأكيد الاطلاع على الوثيقة يُحفظ بالرقم الذي طوبق ومن أكده ومتى. وحفظ المسودة من جديد لا يغيّر
     * تاريخ تأكيد سابق على الرقم نفسه.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>|null  $before
     * @return array<string, mixed>
     */
    private static function confirmed(array $input, User $by, ?array $before = null): array
    {
        $checked = $input['id_checked'] === true && $input['id_number'] !== '';
        $kept = $before !== null && $before['id_number'] === $input['id_number'] && EngagementInput::isChecked($before) ? $before['id_checked'] : null;

        return ['id_checked' => $checked ? $kept ?? ['number' => $input['id_number'], 'at' => now()->toIso8601String(), 'by' => $by->id] : null] + $input;
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private static function write(Engagement $engagement, array $columns): void
    {
        $previous = $engagement->user;
        $engagement->fill($columns);

        // البريد الأول قد يكون لشخص آخر: لا يبقى له وصول إلى العقد من لحظة تصحيحه.
        if ($previous !== null && $previous->email !== $engagement->email) {
            $engagement->user_id = null;
            $engagement->unsetRelation('user');
        }

        $engagement->save();
        $previous !== null && $engagement->user_id === null && EngagementAccounts::release($previous);
    }

    /**
     * يحفظ الملف قبل العقد، ويحذفه إن تعذّر حفظ العقد.
     *
     * @param  callable(array<string, string>): Engagement  $save
     */
    private static function withProof(Project $project, ?UploadedFile $proof, callable $save): Engagement
    {
        if ($proof === null) {
            return $save([]);
        }

        // الاسم للعرض وحده. الملف يُحفظ باسم عشوائي بلا امتداد.
        $path = Storage::disk('local')->putFileAs('engagements/'.$project->id.'/proofs', $proof, Str::random(40));
        throw_if($path === false, RuntimeException::class, 'File write failed.');

        try {
            return $save(['proof_path' => $path, 'proof_name' => Str::limit(preg_replace('/[\x00-\x1F\x7F"\/\\\\]+/u', ' ', $proof->getClientOriginalName()) ?? 'file', 200, '')]);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);

            throw $error;
        }
    }
}
