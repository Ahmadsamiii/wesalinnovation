<?php

namespace App\Support\Contracts;

use App\Enums\AccountKind;
use App\Enums\UserStatus;
use App\Models\Contract;
use App\Models\ContractDetails;
use App\Models\User;
use App\Support\CompanyEmail;
use App\Support\Pdf\Typesetter;
use App\Support\Projects\Members;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** بيانات الجهة والمفوّض بالتوقيع: يكتبها مالك المشروع، ويعيدها المدير إليه بملاحظة. */
class Details
{
    public const AUTH_TYPES = ['board', 'poa', 'register', 'bylaws', 'letter', 'other'];

    private const FILES = 'pdf,jpg,jpeg,png';

    /** ما أُرسل أو حُفظ، وإلا ما ورد في اعتماد العرض ليراجعه المالك. */
    public static function current(Contract $contract, User $owner): ContractDetails
    {
        if ($contract->details !== null) {
            return $contract->details;
        }

        $approval = $contract->project->approvals()->where('outcome', '!=', 'second')->orderBy('id')->first();
        $own = $approval !== null && $approval->user_id === $owner->id;

        $english = app()->getLocale() === 'en' ? $owner->name_en : null;

        return new ContractDetails([
            'entity_name' => $contract->project->client->text('name'),
            'rep_name' => $english ?: ($own ? $approval->approver_name : $owner->name),
            'rep_email' => $owner->email,
            'rep_phone' => $own ? $approval->approver_phone : $owner->phone,
        ]);
    }

    /**
     * الحفظ يقبل النقص، والإرسال لا يقبله.
     *
     * @return array<string, mixed>
     */
    public static function rules(bool $send, bool $same, bool $hasFile): array
    {
        $need = $send ? 'required' : 'nullable';
        $signatory = $same ? 'exclude' : $need;
        $phone = ['string', 'max:20', 'regex:/^\+?[0-9 ]{8,19}$/'];
        $email = ['string', 'max:255', 'regex:/\A[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+\z/'];

        // تُكتب هذه البيانات في ملف العقد، فيُعرف هنا ما لا يستطيع رسمه.
        $text = ['string', function (string $field, mixed $value, Closure $fail): void {
            is_string($value) && Typesetter::unsupported($value) !== [] && $fail(__('contracts.server.invalid.characters'));
        }];

        return [
            'entity_name' => [$need, ...$text, 'max:200'],
            'license' => [$need, ...$text, 'max:60'],
            'address' => [$need, ...$text, 'max:300'],
            'same_person' => ['sometimes', 'boolean'],
            'signatory_name' => [$signatory, ...$text, 'max:100'],
            'signatory_title' => [$need, ...$text, 'max:100'],
            'signatory_email' => [$signatory, ...$email],
            'signatory_phone' => [$signatory, ...$phone],
            'auth_type' => [$need, 'in:'.implode(',', self::AUTH_TYPES)],
            'auth_number' => ['nullable', ...$text, 'max:60'],
            'auth_date' => [$need, 'date_format:Y-m-d', 'after:1990-01-01', 'before:tomorrow'],
            'authorization' => [$send && ! $hasFile ? 'required' : 'nullable', 'file', 'max:20480', 'mimes:'.self::FILES, 'extensions:'.self::FILES],
            'rep_name' => [$need, ...$text, 'max:100'],
            'rep_email' => [$need, ...$email],
            'rep_phone' => [$need, ...$phone],
        ];
    }

    /** بريد الشركة وحسابات موظفيها ومقدمي خدماتها والحسابات الموقوفة لا توقّع عن العميل. */
    public static function canSign(string $email): bool
    {
        $email = mb_strtolower($email);

        return ! CompanyEmail::isCompany($email)
            && ! User::where('email', $email)->where(fn ($query) => $query
                ->where('kind', '!=', AccountKind::Client)->orWhere('status', UserStatus::Suspended))->exists();
    }

    /**
     * @param  array<string, mixed>  $data  الحقول، ومعها intent: حفظ أو إرسال
     */
    public static function save(Contract $contract, User $by, ?string $seen, array $data): Contract
    {
        $send = Arr::pull($data, 'intent') === 'send';
        $file = Arr::pull($data, 'authorization');
        $stored = $file instanceof UploadedFile ? self::storeFile($contract, $file) : null;

        try {
            $old = null;
            $moved = Flow::run($contract, ['details'], $seen, function (Contract $locked) use ($by, $data, $send, $stored, &$old): void {
                Flow::mustAct($by, $locked);
                $details = $locked->details()->firstOrNew();
                $old = $stored === null ? null : $details->auth_path;
                $details->fill(self::signatory($data) + ($stored ?? []));
                $details->fill($send ? ['status' => 'sent', 'note' => null, 'sent_by' => $by->id, 'sent_at' => now()] : [])->save();

                if ($send) {
                    Flow::log($locked, 'details_sent', $by, ['role' => 'client']);
                    Flow::enter($locked, 'request');
                }
            });
        } catch (Throwable $error) {
            $stored === null || Storage::disk('local')->delete($stored['auth_path']);

            throw $error;
        }

        $old === null || Storage::disk('local')->delete($old);
        $send && ContractMails::entered($moved, $by);

        return $moved;
    }

    /** تُعاد قبل طلب العقد. وبعده إن طلب العميل تعديلها، أو غيّر نص العقد ما لا يطابقها. */
    public static function canReturn(Contract $contract): bool
    {
        $version = $contract->step === 'drafting' ? $contract->current() : null;

        return $contract->step === 'request'
            || (in_array($contract->step, ContractAccess::INTERNAL, true) && $contract->details?->status === 'change_requested')
            || ($version !== null && PartyData::mismatched($version) !== []);
    }

    /** يعيد المدير البيانات إلى العميل بملاحظة. */
    public static function giveBack(Contract $contract, User $by, ?string $seen, string $note): void
    {
        $moved = Flow::run($contract, ContractAccess::INTERNAL, $seen, function (Contract $locked) use ($by, $note): void {
            if (! self::canReturn($locked)) {
                throw new StepMoved;
            }

            self::toClient($locked, $by, 'details_returned', $note);
        });
        ContractMails::returned($moved, $by);
    }

    /**
     * يعيد مدير المشروع العقد من توقيع العميل إلى بيانات الجهة ليُصحَّح المفوّض. لا يُستدعى بعد
     * أي توقيع، ولا يبقى للمفوّض السابق وصول إن دخل المشروع للتوقيع وحده.
     */
    public static function reopen(Contract $contract, User $by, ?string $seen, string $note): void
    {
        $moved = Flow::run($contract, ['client_sign'], $seen, function (Contract $locked) use ($by, $note): void {
            if ($locked->signatures()->exists()) {
                throw new StepMoved;
            }

            if ($locked->signatory_added && $locked->signatory !== null) {
                Members::release($locked->project, $locked->signatory, $by);
            }

            $locked->update(['signatory_id' => null, 'signatory_added' => false]);
            self::toClient($locked, $by, 'signing_returned', $note);
        });
        ContractMails::returned($moved, $by);
    }

    private static function toClient(Contract $contract, User $by, string $event, string $note): void
    {
        $role = in_array('pm', ContractAccess::capacities($by, $contract), true) ? 'pm' : 'admin';
        $contract->details->update(['status' => 'returned', 'note' => $note]);
        Flow::log($contract, $event, $by, ['role' => $role, 'reason' => $note]);
        Flow::enter($contract, 'details');
    }

    /** يطلب العميل تعديل ما أرسله، قبل أن تصله المسودة. */
    public static function requestChange(Contract $contract, User $by, string $note): void
    {
        $moved = Flow::run($contract, ContractAccess::INTERNAL, null, function (Contract $locked) use ($by, $note): void {
            $locked->details->update(['status' => 'change_requested', 'note' => $note]);
            Flow::log($locked, 'change_requested', $by, ['role' => 'client', 'reason' => $note]);
        });
        ContractMails::changeRequested($moved, $by);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function signatory(array $data): array
    {
        $data['same_person'] = (bool) ($data['same_person'] ?? false);

        if ($data['same_person']) {
            foreach (['name', 'email', 'phone'] as $field) {
                $data['signatory_'.$field] = $data['rep_'.$field] ?? null;
            }
        }

        foreach (['signatory_email', 'rep_email'] as $field) {
            $data[$field] = isset($data[$field]) ? mb_strtolower($data[$field]) : null;
        }

        return $data;
    }

    /**
     * @return array{auth_path: string, auth_name: string}
     */
    private static function storeFile(Contract $contract, UploadedFile $file): array
    {
        $path = Storage::disk('local')->putFileAs('contracts/'.$contract->id, $file, Str::random(40));
        throw_if($path === false, RuntimeException::class, 'File write failed.');
        $name = preg_replace('/[\x00-\x1F\x7F"\/\\\\]+/u', ' ', $file->getClientOriginalName()) ?? 'file';

        return ['auth_path' => $path, 'auth_name' => Str::limit($name, 200, '')];
    }
}
