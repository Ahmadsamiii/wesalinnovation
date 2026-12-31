<?php

namespace App\Support\Engagements;

use App\Enums\UserStatus;
use App\Models\Engagement;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\Roster;
use App\Support\Projects\WorkingDays;
use App\Support\SafeMail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * التذكير اليومي بعقود الخدمات المتوقفة، وتنبيه قرب نهاية النافذ منها. يُعد الموعد نفسه لا
 * وصول الرسالة، فيصل خبر التأخر إلى مدير المشروع ولو تعذّر البريد.
 */
class EngagementReminders
{
    private Roster $roster;

    private function __construct(private readonly CarbonImmutable $today)
    {
        $this->roster = new Roster;
    }

    public static function run(): void
    {
        $reminders = new self(WorkingDays::today());
        // موعد النهاية لا يؤجله يوم إجازة، والتذكير لا يصل فيه.
        $reminders->ending();
        WorkingDays::count($reminders->today, $reminders->today) > 0 && $reminders->waiting();
    }

    private function waiting(): void
    {
        // مسودة لم تُرسل بعد شأن صاحبها. وما أُعيد بملاحظة ينتظره.
        Engagement::whereIn('step', EngagementAccess::OPEN)->where(fn ($query) => $query->where('step', '!=', 'draft')->orWhereNotNull('current_version_id'))
            ->with(EngagementAccess::PEOPLE)->orderBy('id')->get()
            ->filter($this->isDue(...))->each($this->remind(...));
    }

    /** مضى على الخطوة أو على آخر تذكير ما يكفي من أيام العمل. */
    private function isDue(Engagement $engagement): bool
    {
        $last = $engagement->reminded_on?->toDateString() ?? $engagement->step_since->copy()->timezone('Asia/Riyadh')->toDateString();
        $every = (int) config($engagement->step === 'person' ? 'engagements.person_reminder_days' : 'engagements.staff_reminder_days');

        return WorkingDays::count(CarbonImmutable::parse($last)->addDay(), $this->today) >= $every;
    }

    private function remind(Engagement $engagement): void
    {
        $holders = EngagementAccess::waiting($engagement, $this->roster);
        $key = EngagementMails::key($engagement);

        foreach ($holders as $user) {
            self::deliver($engagement, ['returned' => 'r_draft', 'vacant' => 'vacant'][$key] ?? 'r_'.$key, $user);
        }

        $told = $engagement->reminders_sent >= config('engagements.late_after') && $engagement->late_notified_at === null
            && $this->told($engagement, $holders)->filter(fn (User $user): bool => self::deliver($engagement, 'late', $user))->isNotEmpty();
        // يُكتب على الخطوة التي قُرئت وحدها، فلا يُعد التذكير على خطوة انتقل إليها العقد الآن.
        Engagement::whereKey($engagement->id)->where('step', $engagement->step)->update([
            'reminders_sent' => $engagement->reminders_sent + 1, 'reminded_on' => $this->today->toDateString(),
        ] + ($told ? ['late_notified_at' => now()] : []));
    }

    /**
     * من يُبلَّغ بالتأخر: مدير المشروع، ثم مدير النظام. ولا يُبلَّغ أحد بتأخر نفسه.
     *
     * @param  Collection<int, User>  $holders
     * @return Collection<int, User>
     */
    private function told(Engagement $engagement, Collection $holders): Collection
    {
        foreach ([collect(array_filter([EngagementAccess::manager($engagement, $this->roster)])), ContractAccess::admins($this->roster)] as $people) {
            $others = $people->reject(fn (User $user): bool => $holders->contains('id', $user->id));

            if ($others->isNotEmpty()) {
                return $others;
            }
        }

        return collect();
    }

    /** قرب النهاية. العدد المحفوظ مع العقد النافذ هو ما أُرسل من تنبيهاتها. */
    private function ending(): void
    {
        $marks = config('engagements.ending_days');
        $running = Engagement::where('step', 'done')->whereNull('ended_at')->with(EngagementAccess::PEOPLE)
            ->whereDate('ends_on', '>=', $this->today->toDateString())->whereDate('ends_on', '<=', $this->today->addDays(max($marks))->toDateString())->get();

        foreach ($running as $engagement) {
            $due = $this->due($engagement, $marks);

            if ($due > $engagement->reminders_sent) {
                $engagement->update(['reminders_sent' => $due, 'reminded_on' => $this->today->toDateString()]);
                EngagementMails::ending($engagement);
            }
        }
    }

    /**
     * كم تنبيهًا حل موعده: قبل 30 يومًا ثم 7 أيام، أو مرة واحدة قبل 3 أيام عمل في عقد التنفيذ وحده.
     * وعقد بقي له أقل من 7 أيام يصله تنبيه واحد، لا اثنان في يوم واحد.
     *
     * @param  list<int>  $marks
     */
    private function due(Engagement $engagement, array $marks): int
    {
        $end = CarbonImmutable::parse($engagement->ends_on->toDateString());

        if (! $engagement->hasSupport()) {
            return $this->today >= WorkingDays::before($end->subDay(), (int) config('engagements.delivery_ending_days'))[0] ? 1 : 0;
        }

        return count(array_filter($marks, fn (int $mark): bool => $this->today->diffInDays($end) <= $mark));
    }

    private static function deliver(Engagement $engagement, string $key, User $user): bool
    {
        return $user->status !== UserStatus::Suspended
            && SafeMail::send($user->inbox(), EngagementMails::mail($engagement, $key, $user), $user->locale ?: 'ar', $user->id);
    }
}
