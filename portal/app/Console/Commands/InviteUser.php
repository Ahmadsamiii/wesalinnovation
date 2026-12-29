<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\Gender;
use App\Enums\Honorific;
use App\Enums\LinkPurpose;
use App\Enums\UserStatus;
use App\Mail\InvitationMail;
use App\Models\Department;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\Audit;
use App\Support\CompanyEmail;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

#[Signature('portal:invite {email : بريد الشركة} {--personal= : البريد الشخصي} {--name=} {--name-en=} {--gender= : male أو female} {--honorific= : hrh أو hh أو mali أو fadl أو sheikh أو prof أو dr أو eng أو ust، ويغيّره المدعو عند التفعيل} {--title=} {--title-en=} {--department= : رمز القسم}')]
#[Description('ينشئ حسابًا في البوابة ويرسل دعوة التفعيل إلى البريد الشخصي')]
class InviteUser extends Command
{
    public function handle(): int
    {
        $data = $this->formData();
        $validator = Validator::make($data, $this->rules());

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        if (($code = $this->option('department')) !== null) {
            $data['department_id'] = Department::where('code', $code)->value('id');

            if ($data['department_id'] === null) {
                $this->error('No department with code '.$code);

                return self::FAILURE;
            }
        }

        $user = $this->save($data);

        if ($user === null) {
            $this->error('This account cannot be invited: it is already active, or it belongs to a client.');

            return self::FAILURE;
        }

        $this->send($user);
        $this->info('Invitation sent to the personal email of '.$user->email);

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        return [
            'email' => Str::lower((string) $this->argument('email')),
            'personal_email' => $this->option('personal'),
            'name' => $this->option('name'),
            'name_en' => $this->option('name-en'),
            'gender' => $this->option('gender'),
            'honorific' => $this->option('honorific'),
            'job_title' => $this->option('title'),
            'job_title_en' => $this->option('title-en'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'email' => CompanyEmail::rules(),
            'personal_email' => ['required', 'email'],
            'name' => ['required', 'string', 'max:100'],
            'name_en' => ['nullable', 'string', 'max:100'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'honorific' => ['nullable', Honorific::rule($this->option('gender'))],
            'job_title' => ['nullable', 'string', 'max:100'],
            'job_title_en' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * دعوة جديدة لمن لم يفعّل حسابه بعد تحدّث بياناته. الحساب المفعّل لا يُمس.
     *
     * @param  array<string, mixed>  $data
     */
    private function save(array $data): ?User
    {
        $user = User::firstOrNew(['email' => $data['email']]);

        // حساب العميل لا يتحول إلى موظف بدعوة: يُعالج بيد، فلا تختلط صلاحياته.
        if ($user->exists && ($user->isClient() || $user->status !== UserStatus::Invited)) {
            return null;
        }

        $user->fill($data + ['status' => UserStatus::Invited])->save();

        return $user;
    }

    private function send(User $user): void
    {
        $expires = now()->addHours(config('portal.invite_hours'));
        $token = AccountLinks::issue($user, LinkPurpose::Invite, $expires);
        Mail::to($user->personal_email)->locale($user->locale ?? 'ar')
            ->send(new InvitationMail($user, route('activate', $token)));
        Audit::record(AuditAction::Invited, $user, meta: ['department' => $user->department_id, 'by' => Audit::operator()]);
    }
}
