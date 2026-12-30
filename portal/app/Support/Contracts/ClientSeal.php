<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\User;
use App\Support\Pdf\Picture;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** ختم الجهة الرقمي: اختياري، يرفعه مالك المشروع أو يغيّره حتى يوقّع المدير التنفيذي. */
class ClientSeal
{
    private const MAX_KILOBYTES = 5120;

    /** لا يُغيَّر الختم بعد اكتمال العقد. */
    public static function isOpen(Contract $contract): bool
    {
        return ! $contract->isDone();
    }

    /**
     * @return list<mixed>
     */
    public static function rules(string $need): array
    {
        return [$need, 'bail', 'file', 'max:'.self::MAX_KILOBYTES, 'mimes:png', 'extensions:png', function (string $field, mixed $file, Closure $fail): void {
            try {
                Picture::png($file->getRealPath());
            } catch (InvalidArgumentException) {
                $fail(__('contracts.server.invalid.seal'));
            }
        }];
    }

    public static function store(Contract $contract, User $by, UploadedFile $file): void
    {
        $path = Storage::disk('local')->putFileAs('contracts/'.$contract->id, $file, Str::random(40));
        throw_if($path === false, RuntimeException::class, 'File write failed.');

        try {
            self::change($contract, $by, $path);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);

            throw $error;
        }
    }

    public static function remove(Contract $contract, User $by): void
    {
        self::change($contract, $by, null);
    }

    /** مسار الختم المحفوظ، أو null: العقد يصدر من دونه. */
    public static function file(Contract $contract): ?string
    {
        $path = $contract->details?->seal_path;

        if ($path === null) {
            return null;
        }

        if (! Storage::disk('local')->exists($path)) {
            Log::warning('Client seal is missing', ['contract' => $contract->id]);

            return null;
        }

        return Storage::disk('local')->path($path);
    }

    /** علامة الختم القائم، ليُعرف تغيّره بين فتح صفحة التوقيع وتأكيده. */
    public static function mark(Contract $contract): string
    {
        $path = $contract->details?->seal_path;

        return $path === null ? '' : hash('sha256', $path);
    }

    /** صورة الختم داخل الصفحة نفسها، فلا يكون له رابط يُفتح من خارجها. */
    public static function preview(?string $path): ?string
    {
        $data = $path === null ? null : Storage::disk('local')->get($path);

        return $data === null ? null : 'data:image/png;base64,'.base64_encode($data);
    }

    /** يُبدَّل المسار والعقد مقفل، ثم يُحذف الملف السابق. */
    private static function change(Contract $contract, User $by, ?string $path): void
    {
        $old = null;
        $open = array_values(array_diff(Flow::STEPS, ['done']));

        Flow::run($contract, $open, null, function (Contract $locked) use ($by, $path, &$old): void {
            $details = $locked->details()->firstOrNew();
            $old = $details->seal_path;

            if ($old === $path) {
                return;
            }

            $details->fill(['seal_path' => $path])->save();
            Flow::log($locked, $path === null ? 'seal_removed' : ($old === null ? 'seal_added' : 'seal_replaced'), $by, ['role' => 'client']);
        });

        $old === null || Storage::disk('local')->delete($old);
    }
}
