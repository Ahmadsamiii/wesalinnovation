<?php

namespace App\Support\Meetings;

use App\Models\Meeting;
use Carbon\CarbonInterface;

/** تذكير الجهة ومن دعتهم باجتماع الانطلاق: صباح يومه، وقبل بدئه بساعة تقريبًا. */
class Reminders
{
    /** ساعة الصباح بتوقيت الرياض. */
    private const MORNING = 7;

    /** يصل التذكير الثاني قبل البدء بما بين ستين دقيقة وخمس وستين. */
    private const HOUR = 65;

    /** آخر وقت يصل فيه تذكير الساعة، قبل البدء بدقائق. */
    private const LATEST = 40;

    /** من حجز أو غيّر قبل البدء بأقل من هذا لا يصله تذكير الساعة، فهو قريب من رسالة التأكيد. */
    private const SETTLED = 90;

    /** عدد الرسائل المجدولة في هذه الدورة. */
    public static function run(): int
    {
        $sent = 0;
        $meetings = Meeting::upcoming()->where('kind', 'kickoff')->where('starts_at', '>', now())
            ->where(fn ($query) => $query->whereNull('remind_morning_at')->orWhereNull('remind_hour_at'))->get();

        foreach ($meetings as $meeting) {
            $sent += self::send($meeting, 'remind_morning_at', 'morning', self::morning($meeting));
            $sent += self::send($meeting, 'remind_hour_at', 'hour', self::hourIsDue($meeting) && self::settled($meeting, $meeting->start()->subMinutes(self::SETTLED)));
        }

        return $sent;
    }

    private static function morning(Meeting $meeting): bool
    {
        $at = $meeting->start()->startOfDay()->addHours(self::MORNING);

        // بعد أن يقترب وقت تذكير الساعة لا حاجة إلى تذكير الصباح.
        return now()->greaterThanOrEqualTo($at) && now()->lessThan($meeting->start()->subMinutes(self::HOUR)) && self::settled($meeting, $at->subMinutes(30));
    }

    /** وقت تذكير الساعة، ولا يصل بعد أن يقترب البدء أكثر من هذا فيفقد معناه. */
    private static function hourIsDue(Meeting $meeting): bool
    {
        return now()->greaterThanOrEqualTo($meeting->start()->subMinutes(self::HOUR)) && now()->lessThanOrEqualTo($meeting->start()->subMinutes(self::LATEST));
    }

    /** لا تصل رسالة التذكير بعد التأكيد بقليل، ولا بعد بدء الاجتماع: آخر تغيير على الموعد كان قبل هذا الوقت. */
    private static function settled(Meeting $meeting, CarbonInterface $before): bool
    {
        return $meeting->updated_at->lessThanOrEqualTo($before) && now()->lessThan($meeting->starts_at);
    }

    /**
     * يحجز الإرسال بتحديث واحد، فلا يتكرر إن عملت الجدولة مرتين، ولا يمضي إن نُقل الموعد أو أُلغي منذ قراءته.
     * الإرسال بعد الحجز مرة واحدة: ما تعذر على خادم البريد لا يُعاد.
     */
    private static function send(Meeting $meeting, string $column, string $event, bool $due): int
    {
        if (! $due || $meeting->{$column} !== null || Meeting::whereKey($meeting->id)->whereNull($column)->whereNotNull('slot')->where('starts_at', $meeting->starts_at)->toBase()->update([$column => now()]) !== 1) {
            return 0;
        }

        Booking::tellOrganisation($meeting, $event);

        return count($meeting->recipients());
    }
}
