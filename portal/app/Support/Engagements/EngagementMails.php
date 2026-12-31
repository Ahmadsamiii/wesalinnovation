<?php

namespace App\Support\Engagements;

use App\Enums\AuditAction;
use App\Enums\LinkPurpose;
use App\Enums\UserStatus;
use App\Mail\EngagementMail;
use App\Models\Engagement;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\Audit;
use App\Support\Projects\Notify;
use App\Support\Staff\InviteRenewal;
use Illuminate\Support\Collection;

/** رسائل عقد الخدمات: واحدة لكل شخص، ولا رسالة لمن نفّذ الخطوة، ولا مبلغ في أي منها. */
class EngagementMails
{
    /** وصل العقد إلى خطوة جديدة: يُبلَّغ من تنتظره. */
    public static function entered(Engagement $engagement, User $by): void
    {
        $key = self::key($engagement);
        self::toAll($engagement, $key, EngagementAccess::waiting($engagement)->reject(fn (User $user): bool => $user->id === $by->id));
    }

    /** أُعيد بملاحظة: تصل إلى مدير المشروع. */
    public static function returned(Engagement $engagement, User $by): void
    {
        self::toAll($engagement, 'returned', EngagementAccess::waiting($engagement)->reject(fn (User $user): bool => $user->id === $by->id));
    }

    /** أُلغي بعد أن وصل إلى مقدم الخدمة: يُبلَّغ. ومن لم يصله العقد لا يصله شيء. */
    public static function cancelled(Engagement $engagement): void
    {
        self::toAll($engagement, 'cancelled', self::person($engagement));
    }

    /** اكتمل التوقيعان: خبر لمدير المشروع، ونسخة موقّعة لمقدم الخدمة وحده. */
    public static function signed(Engagement $engagement): void
    {
        self::toAll($engagement, 'signed', self::manager($engagement));
        self::toAll($engagement, 'copy', self::person($engagement));
    }

    /** قرب النهاية: لمدير المشروع ومقدم الخدمة. */
    public static function ending(Engagement $engagement): void
    {
        self::toAll($engagement, 'ending', self::manager($engagement));
        self::toAll($engagement, 'ending_person', self::person($engagement));
    }

    /** أنهاه مدير المشروع قبل موعده: يُبلَّغ مقدم الخدمة، وسبب الإنهاء لا يصله. */
    public static function ended(Engagement $engagement): void
    {
        self::toAll($engagement, 'ended', self::person($engagement));
    }

    /** سُجل تاريخ نهاية أبعد: يُبلَّغ مقدم الخدمة. */
    public static function extended(Engagement $engagement): void
    {
        self::toAll($engagement, 'extended', self::person($engagement));
    }

    /** مفتاح رسالة الخطوة القائمة. ولا أحد يوقّع عن الشركة: رسالة إلى مدير النظام بما يلزم. */
    public static function key(Engagement $engagement): string
    {
        return EngagementSigning::blocked($engagement) ? 'vacant' : ['person' => 'sign', 'draft' => 'returned'][$engagement->step] ?? $engagement->step;
    }

    public static function mail(Engagement $engagement, string $key, User $user): EngagementMail
    {
        return (new EngagementMail($engagement, $key, EngagementMail::page($engagement), self::activation($user)))->greet($user);
    }

    /** رابط تفعيل لمن لم يفعّل حسابه، يتجدد مع كل تذكير ولا يُبطل ما قبله. كلها تبطل حين يفعّله. */
    private static function activation(User $user): ?string
    {
        if (! InviteRenewal::allows($user)) {
            return null;
        }

        $token = AccountLinks::add($user, LinkPurpose::Invite, now()->addHours(config('portal.invite_hours')));
        Audit::record(AuditAction::Invited, $user, meta: ['with' => 'engagement_mail']);

        return route('activate', $token);
    }

    /** @return Collection<int, User> */
    private static function manager(Engagement $engagement): Collection
    {
        return collect(array_filter([EngagementAccess::manager($engagement)]));
    }

    /** @return Collection<int, User> */
    private static function person(Engagement $engagement): Collection
    {
        return collect(array_filter([$engagement->user]));
    }

    /** @param  Collection<int, User>  $users */
    private static function toAll(Engagement $engagement, string $key, Collection $users): void
    {
        foreach ($users->unique('id') as $user) {
            if ($user->status !== UserStatus::Suspended) {
                Notify::send($user, self::mail($engagement, $key, $user));
            }
        }
    }
}
