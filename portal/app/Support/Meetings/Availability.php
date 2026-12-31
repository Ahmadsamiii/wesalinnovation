<?php

namespace App\Support\Meetings;

use App\Models\Meeting;
use App\Models\MeetingHours;
use App\Models\User;
use App\Support\Projects\WorkingDays;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/** أوقات مدير واحد: ما فتحه منها، وما حُجز، وما بقي لمن يحجز. */
class Availability
{
    /** @var array<string, array{hours: list<int>|null, closed: list<int>}>|null */
    private ?array $chosen = null;

    /** @var array<string, array<int, Meeting>>|null */
    private ?array $booked = null;

    /** @param  int|null  $until  آخر ساعة تنتهي عندها الاجتماعات، وإلا فنهاية يوم العمل المعتادة. */
    public function __construct(public readonly User $host, private readonly ?int $until = null) {}

    /**
     * أيام العمل المعروضة من اليوم.
     *
     * @return list<CarbonImmutable>
     */
    public function days(): array
    {
        return WorkingDays::from(WorkingDays::today(), config('portal.meeting.days'));
    }

    /**
     * ساعات البدء التي فتحها المدير في اليوم، والأصل أنها مفتوحة كلها.
     *
     * @return list<int>
     */
    public function hours(string $day): array
    {
        $chosen = $this->chosen();
        $hours = $chosen[$day]['hours'] ?? $chosen[MeetingHours::USUAL]['hours'] ?? MeetingTime::starts();

        return array_values(array_diff(array_intersect(MeetingTime::starts(), $hours), $chosen[$day]['closed'] ?? []));
    }

    /** لليوم أوقات خاصة به، لا يتبع فيها أوقات كل الأيام. */
    public function isSpecial(string $day): bool
    {
        return isset($this->chosen()[$day]['hours']);
    }

    /** في اليوم ما يخالف أوقات كل الأيام، ولو وقت واحد أُغلق مع إلغاء موعد. */
    public function isChanged(string $day): bool
    {
        return isset($this->chosen()[$day]);
    }

    /**
     * الاجتماعات المحجوزة في اليوم، كل منها بساعته.
     *
     * @return array<int, Meeting>
     */
    public function booked(string $day): array
    {
        if ($this->booked === null) {
            $this->booked = [];

            foreach (Meeting::upcoming()->where('manager_id', $this->host->id)->get() as $meeting) {
                $this->booked[$meeting->start()->toDateString()][$meeting->start()->hour] = $meeting;
            }
        }

        return $this->booked[$day] ?? [];
    }

    /**
     * ما يراه من يحجز: الأيام التي فيها وقت متاح وساعاتها، بلا المغلق والمحجوز وما اقترب وقته.
     *
     * @return array<string, list<int>>
     */
    public function open(): array
    {
        $soonest = now()->addMinutes(config('portal.meeting.lead_minutes'));
        $open = [];

        foreach ($this->days() as $date) {
            $day = $date->toDateString();
            $hours = array_filter(
                array_diff($this->hours($day), array_keys($this->booked($day))),
                fn (int $hour): bool => MeetingTime::at($day, $hour)->gte($soonest) && ($this->until === null || $hour + (int) ceil(config('portal.meeting.minutes') / 60) <= $this->until),
            );

            if ($hours !== []) {
                $open[$day] = array_values($hours);
            }
        }

        return $open;
    }

    /**
     * @param  list<int>  $hours
     */
    public function save(string $day, array $hours): void
    {
        $hours = array_values(array_intersect(MeetingTime::starts(), $hours));
        $this->change(fn () => MeetingHours::updateOrCreate(['user_id' => $this->host->id, 'day' => $day], ['hours' => $hours, 'closed' => []]));
    }

    /** يعود اليوم إلى الأوقات المعتادة، وتعود المعتادة مفتوحة كلها. */
    public function reset(string $day): void
    {
        $this->change(fn () => MeetingHours::where(['user_id' => $this->host->id, 'day' => $day])->delete());
    }

    /** يُغلق وقت واحد من يوم، ويبقى اليوم تابعًا للأوقات المعتادة إن كان يتبعها. */
    public function close(string $day, int $hour): void
    {
        $this->change(function () use ($day, $hour): void {
            $row = MeetingHours::firstOrNew(['user_id' => $this->host->id, 'day' => $day]);
            $row->fill(['closed' => array_values(array_unique([...$row->closed ?? [], $hour]))])->save();
        });
    }

    /** تغييران في اللحظة نفسها يتتابعان على صف المدير، فلا يمحو أحدهما الآخر. */
    private function change(Closure $write): void
    {
        DB::transaction(function () use ($write): void {
            User::whereKey($this->host->id)->lockForUpdate()->first();
            $write();
        }, 3);
        $this->chosen = null;
    }

    /**
     * @return array<string, array{hours: list<int>|null, closed: list<int>}>
     */
    private function chosen(): array
    {
        return $this->chosen ??= MeetingHours::where('user_id', $this->host->id)->get()
            ->mapWithKeys(fn (MeetingHours $row): array => [$row->day => ['hours' => $row->hours, 'closed' => $row->closed ?? []]])->all();
    }
}
