<?php

namespace App\Support\Engagements;

use App\Enums\AccountKind;
use App\Enums\AuditAction;
use App\Enums\LinkPurpose;
use App\Enums\MemberRole;
use App\Enums\UserStatus;
use App\Models\Engagement;
use App\Models\ProjectMember;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\Audit;
use App\Support\CompanyEmail;
use App\Support\Notices\Notices;
use App\Support\Projects\WorkingDays;
use App\Support\SignIn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** حساب مقدم الخدمة: يُنشأ حين يصل إليه عقده، ويُفتح له المشروع بآخر توقيع، ويُغلق بنهاية العقد. */
class EngagementAccounts
{
    /** طول الاسم في صف العضوية، وهو أقصر من اسم المنشأة في العقد. */
    private const MEMBER_NAME = 100;

    /**
     * سبب رفض البريد، أو لا شيء. بريد الشركة وبريد عميل أو حساب داخلي، ولو كان بريده الشخصي،
     * لا يصير حساب مقدم خدمة.
     *
     * @return 'company'|'client'|'staff'|null
     */
    public static function refusal(string $email): ?string
    {
        $email = mb_strtolower($email);

        if (CompanyEmail::isCompany($email)) {
            return 'company';
        }

        $kinds = User::where('kind', '!=', AccountKind::Provider)
            ->where(fn (Builder $query) => $query->where('email', $email)->orWhere('personal_email', $email))->get()->map(fn (User $user): AccountKind => $user->kind);

        return match (true) {
            $kinds->contains(AccountKind::Client) => 'client',
            $kinds->isNotEmpty() => 'staff',
            default => null,
        };
    }

    /** وصل العقد إلى مقدم الخدمة: يُربط بحسابه، ويُنشأ له حساب مدعو إن لم يكن. يُستدعى والعقد مقفل. */
    public static function invite(Engagement $engagement, User $by): User
    {
        $email = mb_strtolower((string) $engagement->email);

        if ($email === '' || ($refusal = self::refusal($email)) !== null) {
            throw new EngagementRefused('email_'.($refusal ?? 'none'));
        }

        $user = User::where('email', $email)->lockForUpdate()->first();

        if ($user === null) {
            $user = User::create([
                'kind' => AccountKind::Provider, 'status' => UserStatus::Invited, 'email' => $email, 'personal_email' => $email,
                ...self::names($engagement), 'phone' => $engagement->phone,
                // أول رسالة بلغة عقده، ثم يختار لغته من حسابه.
                'locale' => $engagement->locale,
            ]);
            Audit::record(AuditAction::Invited, $user, meta: ['with' => 'engagement', 'by' => $by->id]);
        }

        self::revive($user, $by);
        $engagement->update(['user_id' => $user->id]);

        return $engagement->setRelation('user', $user)->user;
    }

    /**
     * اسم صاحب الحساب: الفرد نفسه، ومن يمثل المنشأة ويوقّع عنها، فلا تُخاطب المنشأة باسم شخص.
     *
     * @return array{name: string, name_en: ?string}
     */
    private static function names(Engagement $engagement): array
    {
        $signer = $engagement->isPerson() ? $engagement->name : $engagement->input['rep_name'];
        $latin = preg_match('/\p{Arabic}/u', $signer) === 1 ? null : $signer;

        return ['name' => $signer, 'name_en' => $engagement->isPerson() ? EngagementInput::name($engagement->input, 'en') : $latin];
    }

    /** بآخر توقيع يدخل المشروع عضوًا في الفريق، بين بداية عقده ونهايته. */
    public static function open(Engagement $engagement, User $by): void
    {
        $member = ProjectMember::firstOrNew(['project_id' => $engagement->project_id, 'user_id' => $engagement->user_id]);
        $member->fill([
            'role' => MemberRole::Team, 'stopped_at' => null, 'stopped_by' => null,
            'invited_by' => $member->invited_by ?? $by->id, 'invited_name' => Str::limit($engagement->name, self::MEMBER_NAME, ''),
            'starts_on' => $engagement->starts_on, 'ends_on' => $engagement->ends_on,
        ])->save();
        self::adjust($member, $by);
    }

    /** تغيّرت مدة العقد أو أُنهي: تتبعه عضوية صاحبه في المشروع. */
    public static function refresh(Engagement $engagement, User $by): void
    {
        $member = ProjectMember::where(['project_id' => $engagement->project_id, 'user_id' => $engagement->user_id, 'role' => MemberRole::Team])->first();

        if ($member === null) {
            return;
        }

        self::adjust($member, $by);
        // تاريخ إطلاق سُجل متأخرًا قد يمد عقدًا أُوقف حساب صاحبه بعد انتهائه.
        $member->stopped_at === null && self::revive($member->user, $by);
    }

    /** المدة من عقوده القائمة في المشروع نفسه، بترتيب بدايتها. فإن لم يبق له فيه عقد أُغلق المشروع له من فوره. */
    private static function adjust(ProjectMember $member, ?User $by): void
    {
        $running = Engagement::where(['project_id' => $member->project_id, 'user_id' => $member->user_id, 'step' => 'done'])
            ->whereNull('ended_at')->whereDate('ends_on', '>=', WorkingDays::today()->toDateString())->orderBy('starts_on')->get();

        if ($running->isNotEmpty()) {
            $member->update(['stopped_at' => null, 'stopped_by' => null, 'starts_on' => $running->first()->starts_on, 'ends_on' => self::lastDay($running)]);
        } elseif ($member->stopped_at === null) {
            $member->update(['stopped_at' => now(), 'stopped_by' => $by?->id]);
            Notices::forget($member->user_id, $member->project_id);
        }
    }

    /**
     * آخر يوم متصل من مدد هذه العقود. عقد يبدأ بعد فاصل لا يُبقي المشروع مفتوحًا فيه، وتنتقل العضوية
     * إلى مدته في التشغيل اليومي بعد انتهاء ما قبله.
     *
     * @param  Collection<int, Engagement>  $running  بترتيب بدايتها
     */
    private static function lastDay(Collection $running): CarbonImmutable
    {
        return $running->reduce(fn (?CarbonImmutable $until, Engagement $next): CarbonImmutable => match (true) {
            $until === null => $next->ends_on,
            $next->starts_on->lte($until->addDay()) => $until->max($next->ends_on),
            default => $until,
        });
    }

    /** تغيّر البريد أو أُلغي العقد قبل نفاذه: رابط التفعيل السابق لا يفتح شيئًا، ما لم ينتظره عقد آخر. */
    public static function release(User $user): void
    {
        Engagement::where(['user_id' => $user->id, 'step' => 'person'])->exists() || AccountLinks::revoke($user, LinkPurpose::Invite);
    }

    /** يوميًا: يُغلق المشروع لمن انتهت مدة عقده، ويُوقف حساب من مضت مدة القراءة على نهاية آخر عقد له. */
    public static function expire(): void
    {
        ProjectMember::where('role', MemberRole::Team)->whereNull('stopped_at')->get()->each(fn (ProjectMember $member) => self::adjust($member, null));
        $idle = User::where('kind', AccountKind::Provider)->where('status', '!=', UserStatus::Suspended)
            ->whereNotIn('id', self::kept()->select('user_id'))->get();

        foreach ($idle as $user) {
            $user->forceFill(['status' => UserStatus::Suspended])->save();
            AccountLinks::revoke($user, LinkPurpose::Invite);
            AccountLinks::revoke($user, LinkPurpose::Reset);
            SignIn::endAllSessions($user);
            Audit::record(AuditAction::AccountSuspended, $user, meta: ['with' => 'engagement']);
        }
    }

    /** حساب أوقفته نهاية عقد سابق يعود كما كان. */
    private static function revive(User $user, User $by): void
    {
        if ($user->status === UserStatus::Suspended) {
            $user->forceFill(['status' => $user->password === null ? UserStatus::Invited : UserStatus::Active])->save();
            Audit::record(AuditAction::AccountRestored, $user, meta: ['with' => 'engagement', 'by' => $by->id]);
        }
    }

    /**
     * العقود التي تُبقي حساب صاحبها: ما لم يُوقَّع بعد، والنافذ، وما لم تمض مدة القراءة بعد نهايته.
     *
     * @return Builder<Engagement>
     */
    private static function kept(): Builder
    {
        $days = (int) config('engagements.read_days');
        // مدة القراءة أيام كاملة: اليوم السابع مفتوح كله، كما تقول صفحة العقد.
        $first = now('Asia/Riyadh')->startOfDay()->subDays($days);
        $moment = $first->copy()->utc();
        $lastDay = $first->toDateString();

        return Engagement::whereNotNull('user_id')->where(fn (Builder $query) => $query
            ->whereIn('step', EngagementAccess::OPEN)
            ->orWhere(fn (Builder $cancelled) => $cancelled->where('step', 'cancelled')->where('step_since', '>=', $moment))
            ->orWhere(fn (Builder $ended) => $ended->where('step', 'done')->where('ended_at', '>=', $moment))
            ->orWhere(fn (Builder $running) => $running->where('step', 'done')->whereNull('ended_at')->whereDate('ends_on', '>=', $lastDay)));
    }
}
