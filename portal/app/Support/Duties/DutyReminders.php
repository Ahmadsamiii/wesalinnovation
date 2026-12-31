<?php

namespace App\Support\Duties;

use App\Enums\DutyOwner;
use App\Mail\DutyMail;
use App\Models\DutyOccurrence;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
use App\Support\Projects\WorkingDays;
use App\Support\SafeMail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * تذكير مسؤول الالتزام قبل موعده بـ30 يومًا ثم 7 أيام ثم يوم واحد، وبعد التأخر مرة واحدة، مع خبر للمدير التنفيذي.
 * لا تذكير إلا لقاعدة أكّد مدير النظام مراجعة المختص لها، ولا لموعد أُنجز. لكل موعد رسالة واحدة في كل مرحلة،
 * والقيد الفريد في duty_reminders هو ما يمنع تكرارها ولو تزامن تشغيلان.
 */
final class DutyReminders
{
    public const LATE = 'late';

    /** @return int عدد المراحل التي أُرسلت */
    public static function run(?CarbonImmutable $today = null): int
    {
        $today ??= WorkingDays::today();
        $sent = 0;

        $open = DutyOccurrence::query()->open()->whereNotNull('due_on')
            ->whereDate('due_on', '<=', $today->addDays(max(config('duties.reminder_days')))->toDateString())
            ->whereHas('rule', fn ($rules) => $rules->where('active', true)->whereNotNull('reviewed_on'))
            ->with('rule')->orderBy('due_on')->orderBy('id')->get();

        foreach ($open as $occurrence) {
            $stage = self::stage($occurrence->daysLeft($today) ?? 0);

            if ($stage !== null && self::claim($occurrence, $stage)) {
                self::tell($occurrence, $stage);
                $sent++;
            }
        }

        return $sent;
    }

    /** مرحلة اليوم: أقرب علامة لم يتجاوزها الموعد، أو التأخر. ولا مرحلة قبل أول علامة. */
    public static function stage(int $days): ?string
    {
        if ($days < 0) {
            return self::LATE;
        }

        $mark = collect(config('duties.reminder_days'))->sort()->first(fn (int $mark): bool => $mark >= $days);

        return $mark === null ? null : 'd'.$mark;
    }

    /** المرحلة لا تُرسل إلا لمن حجزها أولًا. */
    private static function claim(DutyOccurrence $occurrence, string $stage): bool
    {
        return DB::table('duty_reminders')->insertOrIgnore(['duty_occurrence_id' => $occurrence->id, 'stage' => $stage, 'created_at' => now()]) === 1;
    }

    private static function tell(DutyOccurrence $occurrence, string $stage): void
    {
        $owners = self::owners($occurrence);
        $key = match ($stage) {
            self::LATE => 'late',
            'd1' => 'last',
            default => 'before',
        };

        $owners->each(fn (User $user): bool => self::deliver($user, new DutyMail($occurrence, $key, $stage)));

        if ($stage === self::LATE) {
            DutyOwner::Ceo->people()->reject(fn (User $user): bool => $owners->contains('id', $user->id))
                ->each(fn (User $user): bool => self::deliver($user, new DutyMail($occurrence, 'late_ceo', $stage)));
        }
    }

    /**
     * من يتولى الالتزام الآن. وإن لم يكن لدوره أحد فمدير النظام، فلا يبقى تذكير بلا قارئ.
     *
     * @return Collection<int, User>
     */
    private static function owners(DutyOccurrence $occurrence): Collection
    {
        $people = $occurrence->rule->owner->people();

        return $people->isNotEmpty() ? $people : ContractAccess::admins();
    }

    private static function deliver(User $user, DutyMail $mail): bool
    {
        return SafeMail::send($user->inbox(), $mail->greet($user), $user->locale ?: 'ar', $user->id);
    }
}
