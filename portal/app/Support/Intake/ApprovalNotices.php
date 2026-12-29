<?php

namespace App\Support\Intake;

use App\Enums\LinkPurpose;
use App\Enums\UserStatus;
use App\Mail\ManagerNoticeMail;
use App\Mail\OwnerApprovedMail;
use App\Models\OfferApproval;
use App\Models\ProjectMember;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\Contracts\ContractMails;
use App\Support\SafeMail;

/** تنبيه مدير المشروع وبريد مالكه. يُرسل كلٌّ منهما مرة، ويُعاد ما فشل. */
class ApprovalNotices
{
    /** مدة حجز الاعتماد لمن يرسله، فلا يرسل مساران الرسالة نفسها. */
    private const LEASE_MINUTES = 5;

    public static function send(OfferApproval $approval): void
    {
        if (! self::claim($approval)) {
            return;
        }

        try {
            $approval->refresh();
            self::manager($approval);
            self::owner($approval);
            self::failure($approval);
        } finally {
            $approval->forceFill(['mail_claimed_at' => null])->save();
        }
    }

    private static function claim(OfferApproval $approval): bool
    {
        return OfferApproval::whereKey($approval->id)
            ->where(fn ($query) => $query->whereNull('mail_claimed_at')
                ->orWhere('mail_claimed_at', '<', now()->subMinutes(self::LEASE_MINUTES)))
            ->update(['mail_claimed_at' => now()]) === 1;
    }

    private static function manager(OfferApproval $approval): void
    {
        if ($approval->manager_notified_at === null && self::tellManager($approval, $approval->outcome)) {
            $approval->forceFill(['manager_notified_at' => now()])->save();
        }
    }

    private static function owner(OfferApproval $approval): void
    {
        $user = self::recipient($approval);

        if ($user === null || $approval->mail_attempts >= config('intake.mail_attempts')) {
            return;
        }

        $approval->forceFill(['mail_attempts' => $approval->mail_attempts + 1])->save();
        $mail = new OwnerApprovedMail($approval, self::activationUrl($user));

        if (SafeMail::send($user->inbox(), $mail, $user->locale ?: 'ar', $user->id)) {
            $approval->forceFill(['mail_sent_at' => now()])->save();
            // من لم يفعّل حسابه يصله هذا بعد التفعيل.
            $user->status !== UserStatus::Active || ContractMails::details($user, $approval->project);
        }
    }

    /** بعد استنفاد المحاولات يُبلَّغ المدير، ويُعاد تبليغه حتى يصل. */
    private static function failure(OfferApproval $approval): void
    {
        $exhausted = $approval->mail_attempts >= config('intake.mail_attempts');

        if (! $exhausted || $approval->failure_notified_at !== null || self::recipient($approval) === null) {
            return;
        }

        if (self::tellManager($approval, 'mail_failed')) {
            $approval->forceFill(['failure_notified_at' => now()])->save();
        }
    }

    /** من يستحق البريد الآن: لم يصله، ولم يُوقف حسابه ولا عضويته منذ الاعتماد. */
    private static function recipient(OfferApproval $approval): ?User
    {
        $user = $approval->user;

        if ($user === null || $approval->mail_sent_at !== null || $user->status === UserStatus::Suspended) {
            return null;
        }

        $member = ProjectMember::where('project_id', $approval->project_id)
            ->where('user_id', $user->id)->whereNull('stopped_at')->exists();

        return $member ? $user : null;
    }

    private static function tellManager(OfferApproval $approval, string $event): bool
    {
        $manager = User::find($approval->project->manager_id);

        return $manager !== null && $manager->status !== UserStatus::Suspended && SafeMail::send(
            $manager->inbox(), (new ManagerNoticeMail($approval, $event))->greet($manager), $manager->locale ?: 'ar', $manager->id,
        );
    }

    /**
     * رابط تعيين كلمة المرور لحساب عميل لم يفعَّل. حساب الموظف لا يصدر له رابط من
     * طلب لا يُعرف صاحبه: يدخل بدعوته هو.
     */
    private static function activationUrl(User $user): ?string
    {
        if (! $user->isClient() || $user->status !== UserStatus::Invited) {
            return null;
        }

        $token = AccountLinks::issue($user, LinkPurpose::Invite, now()->addHours(config('portal.invite_hours')));

        return route('activate', $token);
    }
}
