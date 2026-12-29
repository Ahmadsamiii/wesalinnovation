<?php

namespace App\Support\Intake;

use App\Enums\LinkPurpose;
use App\Enums\UserStatus;
use App\Mail\ManagerNoticeMail;
use App\Mail\OwnerApprovedMail;
use App\Models\OfferApproval;
use App\Models\User;
use App\Support\AccountLinks;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** بريد مالك المشروع وتنبيه مديره. يُرسل كلٌّ منهما مرة، ويُعاد ما فشل. */
class ApprovalNotices
{
    /** أول إرسال فور الاستلام. */
    public static function send(OfferApproval $approval): void
    {
        self::manager($approval, $approval->user_id === null ? 'second' : 'approved');
        self::owner($approval);
    }

    public static function owner(OfferApproval $approval): void
    {
        $user = $approval->user;

        if ($user === null || $approval->mail_sent_at !== null) {
            return;
        }

        // يُحجز المحاولة أولًا بتحديث مشروط، فلا يرسل مساران الرسالة نفسها.
        $claimed = OfferApproval::whereKey($approval->id)->whereNull('mail_sent_at')
            ->where('mail_attempts', $approval->mail_attempts)->increment('mail_attempts');

        if ($claimed !== 1) {
            return;
        }

        if (self::deliver($approval->ref, $user->email, new OwnerApprovedMail($approval, self::activationUrl($user)), $user)) {
            $approval->forceFill(['mail_sent_at' => now()])->save();

            return;
        }

        if ($approval->mail_attempts + 1 >= config('intake.mail_attempts')) {
            self::manager($approval, 'mail_failed');
        }
    }

    public static function manager(OfferApproval $approval, string $event): void
    {
        $manager = User::find($approval->project->manager_id);

        if ($manager !== null) {
            self::deliver($approval->ref, $manager->email, new ManagerNoticeMail($approval, $event), $manager);
        }
    }

    /** رابط تعيين كلمة المرور لمن لم يفعّل حسابه، وإلا فلا رابط: يدخل بحسابه. */
    private static function activationUrl(User $user): ?string
    {
        if ($user->status !== UserStatus::Invited) {
            return null;
        }

        $token = AccountLinks::issue($user, LinkPurpose::Invite, now()->addHours(config('portal.invite_hours')));

        return route('activate', $token);
    }

    private static function deliver(string $ref, string $email, object $mail, User $user): bool
    {
        try {
            Mail::to($email)->locale($user->locale ?: 'ar')->send($mail);

            return true;
        } catch (Throwable $error) {
            // نوع الخطأ ورقم الاعتماد وحدهما: رسالة الخطأ قد تحمل البريد.
            Log::warning('Approval mail failed', ['ref' => $ref, 'error' => $error::class]);

            return false;
        }
    }
}
