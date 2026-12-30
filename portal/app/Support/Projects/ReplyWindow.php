<?php

namespace App\Support\Projects;

use App\Models\Project;
use App\Models\ProjectGate;
use App\Support\DayFormat;
use Carbon\CarbonImmutable;

/** مهلة الرد على نقطة مفتوحة كما تُعرض: حالتها، وأيام العمل الباقية بعد اليوم، والوقت حتى نهاية آخر يوم. */
class ReplyWindow
{
    private const DAY = 86400;

    /**
     * @param  'unsent'|'open'|'last'|'passed'  $state
     * @param  int  $left  أيام العمل بعد اليوم
     * @param  int  $off  أيام الإجازة ضمن الوقت الباقي، ولا تُحتسب من المهلة
     */
    private function __construct(
        public readonly string $state, public readonly CarbonImmutable $due, public readonly int $left, public readonly int $off,
    ) {}

    public static function of(Project $project, ProjectGate $gate): self
    {
        return self::until($gate, Gates::informed($project, $gate));
    }

    /** المهلة في رسالة تُرسل الآن: من تصله الرسالة بدأت مهلته. */
    public static function inMail(ProjectGate $gate): self
    {
        return self::until($gate, true);
    }

    private static function until(ProjectGate $gate, bool $informed): self
    {
        $today = WorkingDays::today();
        $due = CarbonImmutable::parse($gate->due_on->toDateString());
        $left = WorkingDays::count($today->addDay(), $due);

        return new self(match (true) {
            ! $informed => 'unsent',
            $due->lessThan($today) => 'passed',
            $left === 0 => 'last',
            default => 'open',
        }, $due, $left, max(0, (int) $today->diffInDays($due) - $left));
    }

    /** لحظة الانتهاء: منتصف الليل بعد آخر يوم بتوقيت الرياض. */
    public function endsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->due->toDateString(), 'Asia/Riyadh')->addDay();
    }

    /**
     * الوقت الباقي الآن، ويكمل العد بعده في المتصفح.
     *
     * @return array{days: int, hours: int, minutes: int, seconds: int}
     */
    public function clock(): array
    {
        $rest = max(0, $this->endsAt()->getTimestamp() - now()->getTimestamp());

        return [
            'days' => intdiv($rest, self::DAY), 'hours' => intdiv($rest % self::DAY, 3600),
            'minutes' => intdiv($rest % 3600, 60), 'seconds' => $rest % 60,
        ];
    }

    /**
     * أيام العمل في المهلة، ونسبة ما مضى من كل يوم.
     *
     * @return list<array{date: CarbonImmutable, state: 'done'|'now'|'next', passed: int}>
     */
    public function days(): array
    {
        $today = WorkingDays::today()->toDateString();
        $spent = intdiv(now('Asia/Riyadh')->secondsSinceMidnight() * 100, self::DAY);

        return array_map(fn (CarbonImmutable $day): array => match ($day->toDateString() <=> $today) {
            -1 => ['date' => $day, 'state' => 'done', 'passed' => 100],
            0 => ['date' => $day, 'state' => 'now', 'passed' => (int) $spent],
            1 => ['date' => $day, 'state' => 'next', 'passed' => 0],
        }, WorkingDays::before($this->due, Gates::REPLY_DAYS));
    }

    public function headline(): string
    {
        return $this->state === 'open'
            ? trans_choice('projects.window.left', $this->left, ['days' => $this->left])
            : __('projects.window.'.$this->state);
    }

    /** اليوم بلغة الصفحة: «الأحد 3 يناير 2027». */
    public function date(?string $format = null, ?CarbonImmutable $day = null): string
    {
        return ($day ?? $this->due)->locale(app()->getLocale())->isoFormat($format ?? DayFormat::full());
    }
}
