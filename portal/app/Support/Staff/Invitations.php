<?php

namespace App\Support\Staff;

use App\Enums\AccountKind;
use App\Enums\AuditAction;
use App\Enums\Gender;
use App\Enums\Honorific;
use App\Enums\LinkPurpose;
use App\Enums\UserStatus;
use App\Mail\InvitationMail;
use App\Models\Department;
use App\Models\Project;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Access;
use App\Support\AccountLinks;
use App\Support\Audit;
use App\Support\CompanyEmail;
use App\Support\SafeMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** دعوة موظف، من الشاشة ومن الطرفية بالقواعد نفسها. */
class Invitations
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(?string $gender): array
    {
        $plain = 'not_regex:/[\x00-\x1F<>]|:\/\//';
        // النسخة الإنجليزية تخلو من العربية.
        $latin = 'not_regex:/\p{Arabic}/u';

        return [
            'email' => CompanyEmail::rules(),
            'personal_email' => ['required', 'string', 'max:255', 'email'],
            'name' => ['required', 'string', 'max:100', $plain],
            'name_en' => ['nullable', 'string', 'max:100', $plain, $latin],
            'gender' => ['required', Rule::enum(Gender::class)],
            'honorific' => ['nullable', Honorific::rule($gender)],
            'job_title' => ['nullable', 'string', 'max:100', $plain],
            'job_title_en' => ['nullable', 'string', 'max:100', $plain, $latin],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
        ];
    }

    /**
     * دعوة جديدة لمن لم يفعّل حسابه بعد تحدّث بياناته. الحساب المفعّل والحساب الخارجي لا يُمسان.
     *
     * @param  array<string, mixed>  $data  بيانات اجتازت القواعد
     */
    public static function save(array $data, ?User $by): ?User
    {
        $data['email'] = CompanyEmail::normalize($data['email']);

        return DB::transaction(function () use ($data, $by): ?User {
            $user = User::where('email', $data['email'])->lockForUpdate()->firstOrNew(values: ['email' => $data['email']]);

            if ($user->exists && ! self::renewable($user, $data['personal_email'], $by)) {
                return null;
            }

            $user->fill($data + ['status' => UserStatus::Invited])->save();

            return $user;
        }, 3);
    }

    /** يصدر رابط التفعيل ويرسله إلى البريد الشخصي. */
    public static function send(User $user, ?User $by): bool
    {
        // إن تغيّر البريد الشخصي ظهر ذلك في السجل، بلا العنوان نفسه.
        $moved = ! $user->wasRecentlyCreated && $user->wasChanged('personal_email');
        $token = AccountLinks::issue($user, LinkPurpose::Invite, now()->addHours(config('portal.invite_hours')));
        Audit::record(AuditAction::Invited, $user, meta: [
            'department' => $user->department_id, 'by' => $by?->id ?? Audit::operator(),
        ] + ($moved ? ['personal_changed' => true] : []));

        return SafeMail::send($user->inbox(), new InvitationMail($user, route('activate', $token)), $user->locale ?? 'ar', $user->id);
    }

    /** دعوة لم تُفعّل، ولا يجددها كما طُلب إلا مدير النظام. */
    public static function isPending(string $email): bool
    {
        return User::where(['email' => CompanyEmail::normalize($email), 'kind' => AccountKind::Staff, 'status' => UserStatus::Invited])->exists();
    }

    /**
     * رابط التفعيل يفتح الحساب بكل ما أُسند إليه. فلا يغيّر وجهته، ولا يجدد دعوة من له دور
     * أو مشروع أو قسم، إلا مدير النظام.
     */
    private static function renewable(User $user, string $personal, ?User $by): bool
    {
        if (! $user->isStaff() || $user->status !== UserStatus::Invited) {
            return false;
        }

        return $by === null || Access::isAdmin($by) || (
            mb_strtolower((string) $user->personal_email) === mb_strtolower($personal)
            && ! RoleAssignment::where('user_id', $user->id)->exists()
            && ! Project::where('manager_id', $user->id)->exists()
            && ! Department::where('manager_id', $user->id)->exists()
        );
    }
}
