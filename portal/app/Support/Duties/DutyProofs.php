<?php

namespace App\Support\Duties;

use App\Models\DutyOccurrence;
use App\Models\DutyProof;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** إثباتات الالتزامات: خارج مجلد الموقع باسم عشوائي بلا امتداد، ولا تُنزَّل إلا من مسار يتحقق من الصلاحية. */
final class DutyProofs
{
    /**
     * @return list<string>
     */
    public static function rules(): array
    {
        $types = 'pdf,doc,docx,xls,xlsx,png,jpg,jpeg,zip';

        return ['required', 'file', 'max:20480', 'mimes:'.$types, 'extensions:'.$types];
    }

    public static function full(DutyOccurrence $occurrence): bool
    {
        return $occurrence->proofs()->count() >= (int) config('duties.max_proofs');
    }

    public static function store(DutyOccurrence $occurrence, UploadedFile $upload, User $by): DutyProof
    {
        $path = Storage::disk('local')->putFileAs('duties/'.$occurrence->id, $upload, Str::random(40));
        throw_if($path === false, RuntimeException::class, 'File write failed.');

        return $occurrence->proofs()->create([
            'uploaded_by' => $by->id,
            // الاسم للعرض وحده.
            'original_name' => Str::limit(preg_replace('/[\x00-\x1F\x7F"\/\\\\]+/u', ' ', $upload->getClientOriginalName()) ?? 'file', 200, ''),
            'path' => $path,
            'size' => $upload->getSize(),
        ]);
    }
}
