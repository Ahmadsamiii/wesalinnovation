<?php

namespace App\Support\Engagements;

use App\Models\Engagement;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;

/** ينقل عقد الخدمات بين خطواته: من يملك الخطوة، وأين يصل بعدها، وما يُسجَّل. */
class EngagementFlow
{
    /** مسار العقد كما يُعرض. خطوة الشؤون القانونية تُتجاوز ما دام دورها شاغرًا. */
    public const STEPS = ['draft', 'legal', 'ceo', 'person', 'done'];

    /** محاولات المعاملة. توقيعان في اللحظة نفسها يتنافسان على رقم العقد، فيُعاد التوقيع أكثر من غيره. */
    private const TRIES = 3;

    private const SIGN_TRIES = 5;

    /**
     * ينفّذ الفعل والعقد مقفل، بعد التحقق من أن الخطوة والنسخة هما ما رآه المستخدم.
     *
     * @param  list<string>  $steps  الخطوات التي يصح فيها الفعل
     * @param  array{step?: ?string, version?: int|string|null}  $seen  ما أرسلته الصفحة. الغائب لا يُفحص
     * @param  Closure(Engagement): void  $do
     */
    public static function run(Engagement $engagement, array $steps, array $seen, Closure $do): Engagement
    {
        return DB::transaction(function () use ($engagement, $steps, $seen, $do): Engagement {
            $locked = Engagement::whereKey($engagement->id)->lockForUpdate()->sole();
            $sameStep = blank($seen['step'] ?? null) || $seen['step'] === $locked->step;
            $sameVersion = blank($seen['version'] ?? null) || (int) $seen['version'] === (int) $locked->current_version_id;

            if (! in_array($locked->step, $steps, true) || ! $sameStep || ! $sameVersion) {
                throw new EngagementMoved;
            }

            $do($locked);

            return $locked;
        }, $steps === EngagementSigning::STEPS ? self::SIGN_TRIES : self::TRIES);
    }

    public static function mustAct(User $by, Engagement $engagement, string $action): void
    {
        abort_unless(EngagementAccess::canAct($by, $engagement, $action), 403);
    }

    /** يدخل الخطوة ويبدأ عدّ التذكير من جديد. */
    public static function enter(Engagement $engagement, string $step): void
    {
        $engagement->update(['step' => $step, 'step_since' => now(), 'reminders_sent' => 0, 'reminded_on' => null, 'late_notified_at' => null]);
    }

    /**
     * إرسال المسودة بعد اكتمالها: نسخة جديدة لا تتغير، فلا يُحسب توقيع على ما قبلها.
     *
     * @param  array{step?: ?string, version?: int|string|null}  $seen
     */
    public static function send(Engagement $engagement, User $by, array $seen = []): Engagement
    {
        $moved = self::run($engagement, ['draft'], $seen, function (Engagement $locked) use ($by): void {
            self::mustAct($by, $locked, 'send');

            if (($missing = EngagementInput::missing($locked)) !== []) {
                throw new EngagementRefused('missing', ['list' => implode(__('contracts.server.place.separator'), array_column($missing, 'text'))]);
            }

            $version = $locked->versions()->create([
                'number' => (int) $locked->versions()->max('number') + 1, 'document' => EngagementDocument::of($locked), 'created_by' => $by->id,
            ]);
            $locked->update(['current_version_id' => $version->id]);
            $locked->setRelation('version', $version);
            $vacant = ContractAccess::legalVacant();
            EngagementLog::write($locked, 'sent', $by, ['version' => $version->number]);
            $vacant && EngagementLog::write($locked, 'legal_skipped', $by);
            self::enter($locked, $vacant ? 'ceo' : 'legal');
        });
        EngagementMails::entered($moved, $by);

        return $moved;
    }

    /**
     * اعتماد الشؤون القانونية، وبعده يصل العقد إلى المدير التنفيذي.
     *
     * @param  array{step?: ?string, version?: int|string|null}  $seen
     */
    public static function approve(Engagement $engagement, User $by, array $seen = []): Engagement
    {
        $moved = self::run($engagement, ['legal'], $seen, function (Engagement $locked) use ($by): void {
            self::mustAct($by, $locked, 'approve');
            EngagementLog::write($locked, 'legal_approved', $by, ['version' => $locked->version->number]);
            self::enter($locked, 'ceo');
        });
        EngagementMails::entered($moved, $by);

        return $moved;
    }

    /**
     * إعادة العقد إلى مدير المشروع بملاحظة. التوقيع السابق يبقى محفوظًا على نسخته.
     *
     * @param  array{step?: ?string, version?: int|string|null}  $seen
     */
    public static function return(Engagement $engagement, User $by, array $seen, string $note): Engagement
    {
        $moved = self::run($engagement, ['legal', 'ceo', 'person'], $seen, function (Engagement $locked) use ($by, $note): void {
            self::mustAct($by, $locked, 'return');
            self::note($locked, $by, 'return', $note);
            EngagementLog::write($locked, $locked->step.'_returned', $by, ['version' => $locked->version->number]);
            self::enter($locked, 'draft');
        });
        EngagementMails::returned($moved, $by);

        return $moved;
    }

    /**
     * إلغاء العقد قبل نفاذه. ومن وصله العقد ليوقّعه يُبلَّغ.
     *
     * @param  array{step?: ?string, version?: int|string|null}  $seen
     */
    public static function cancel(Engagement $engagement, User $by, array $seen, string $reason): Engagement
    {
        $moved = self::run($engagement, EngagementAccess::OPEN, $seen, function (Engagement $locked) use ($by, $reason): void {
            self::mustAct($by, $locked, 'cancel');
            self::note($locked, $by, 'cancel', $reason);
            EngagementLog::write($locked, 'cancelled', $by);
            $locked->update(['cancelled_reason' => $reason]);
            self::enter($locked, 'cancelled');
            $locked->user === null || EngagementAccounts::release($locked->user);
        });
        EngagementMails::cancelled($moved);

        return $moved;
    }

    /** إنهاء عقد نافذ: يُغلق المشروع لصاحبه من فوره، ويبقى له أن يقرأ عقده أيامًا. */
    public static function end(Engagement $engagement, User $by, string $reason): Engagement
    {
        $ended = self::run($engagement, ['done'], [], function (Engagement $locked) use ($by, $reason): void {
            self::mustRun($by, $locked, 'end');
            self::note($locked, $by, 'end', $reason);
            EngagementLog::write($locked, 'ended', $by);
            $locked->update(['ended_at' => now(), 'ended_by' => $by->id, 'end_reason' => $reason]);
            EngagementAccounts::refresh($locked, $by);
        });
        EngagementMails::ended($ended);

        return $ended;
    }

    /** تاريخ الإطلاق الفعلي: منه تبدأ مدة الدعم، وبها ينتهي العقد والوصول. */
    public static function launch(Engagement $engagement, User $by, CarbonInterface $on): Engagement
    {
        return self::run($engagement, ['done'], [], function (Engagement $locked) use ($by, $on): void {
            self::mustRun($by, $locked, 'launch');
            $day = $on->toImmutable()->startOfDay();

            if ($day->toDateString() < $locked->starts_on->toDateString() || $day->toDateString() > now('Asia/Riyadh')->toDateString()) {
                throw new EngagementRefused('launch_date');
            }

            EngagementLog::write($locked, 'launched', $by);
            // النهاية تغيرت، فيُعاد تنبيه قربها من أوله.
            $locked->update(['launched_on' => $day, 'ends_on' => $day->addMonthsNoOverflow($locked->support_months), 'reminders_sent' => 0]);
            EngagementAccounts::refresh($locked, $by);
        });
    }

    /**
     * تاريخ نهاية أبعد لعقد التنفيذ وحده: تأخر ما يلزم من الشركة أو العميل، أو بقي مخرج قيد
     * المراجعة. يمتد معه وصول صاحبه إلى المشروع.
     */
    public static function extend(Engagement $engagement, User $by, CarbonInterface $to, string $reason): Engagement
    {
        $moved = self::run($engagement, ['done'], [], function (Engagement $locked) use ($by, $to, $reason): void {
            self::mustRun($by, $locked, 'extend');
            $day = $to->toImmutable()->startOfDay();

            if ($day->toDateString() <= $locked->ends_on->toDateString() || $day->toDateString() < now('Asia/Riyadh')->toDateString()) {
                throw new EngagementRefused('extend_date');
            }

            self::note($locked, $by, 'extend', $reason);
            EngagementLog::write($locked, 'extended', $by, ['from' => $locked->ends_on->toDateString(), 'to' => $day->toDateString()]);
            $locked->update(['ends_on' => $day, 'reminders_sent' => 0]);
            EngagementAccounts::refresh($locked, $by);
        });
        EngagementMails::extended($moved);

        return $moved;
    }

    /** صفحة فُتحت قبل أن يُنهى العقد من غيرها أو تمضي مدته حالتها قديمة، لا صلاحية ناقصة. */
    private static function mustRun(User $by, Engagement $engagement, string $action): void
    {
        if ($engagement->ended_at !== null || ($action === 'end' && $engagement->isOver())) {
            throw new EngagementMoved;
        }

        self::mustAct($by, $engagement, $action);
    }

    private static function note(Engagement $engagement, User $by, string $kind, string $body): void
    {
        if (blank($body)) {
            throw new EngagementRefused('note');
        }

        $engagement->notes()->create([
            'engagement_version_id' => $engagement->current_version_id, 'author_id' => $by->id,
            'role' => EngagementAccess::role($by, $engagement, $kind), 'kind' => $kind, 'body' => $body,
        ]);
    }
}
