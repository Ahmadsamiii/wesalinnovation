<?php

namespace Tests\Feature\Engagements;

use App\Enums\UserStatus;
use App\Models\Engagement;
use App\Support\Engagements\EngagementAccess;
use App\Support\Engagements\EngagementFacts;
use App\Support\Engagements\EngagementFlow;
use App\Support\Engagements\EngagementInput;
use App\Support\Engagements\EngagementMoved;
use App\Support\ProjectAccess;
use Carbon\CarbonImmutable;

/** مدة العقد وما يتبعها: ما انتهت مدته قبل توقيعه، وإنهاؤه، ومدة القراءة بعده، وعقدان بينهما فاصل. */
class EngagementPeriodTest extends EngagementTestCase
{
    /** 5 أيام عمل من الاثنين 4 يناير 2027، وآخرها الأحد 10 يناير. */
    private const SHORT = ['starts_on' => '2027-01-04', 'days' => '5'];

    public function test_a_period_that_is_over_is_not_sent(): void
    {
        $draft = $this->newEngagement(['starts_on' => '2026-10-04']);
        $this->assertSame([['section' => 'terms', 'field' => 'starts_on', 'text' => __('engagements.server.missing.past')]], EngagementInput::missing($draft));
        $this->refused('missing', fn () => EngagementFlow::send($draft, $this->pm));

        // بداية سابقة ومدة لم تنته: يُرسل العقد.
        $running = $this->newEngagement(['starts_on' => '2026-12-20']);
        $this->assertSame([], EngagementInput::missing($running));
    }

    public function test_a_contract_that_ran_out_while_waiting_is_not_signed(): void
    {
        foreach (['ceo', 'person'] as $step) {
            $this->at('2027-01-04 09:00');
            $engagement = $this->reached($step, $this->newEngagement(self::SHORT));
            $by = $step === 'ceo' ? $this->ceo : $this->person();
            $signed = $engagement->signatures()->count();
            $this->at('2027-01-25 09:00');
            $this->refused('past', fn () => $this->signBy($by, $engagement));
            $this->assertSame([$step, null, $signed], [$engagement->fresh()->step, $engagement->fresh()->number, $engagement->signatures()->count()]);

            // لا يصل رمز لتوقيع لن يُقبل.
            $this->on($by)->from(route('engagements.sign', $engagement))->post(route('engagements.sign.store', $engagement), [
                'step' => $step, 'version' => $engagement->current_version_id, 'strokes' => $this->strokes(), 'consent' => '1',
            ])->assertRedirect(route('engagements.sign', $engagement))->assertSessionHas('error', __('engagements.server.refused.past'));
            $this->assertSame('draft', EngagementFlow::return($engagement, $by, [], 'يلزم تاريخ بداية جديد')->step);
        }
    }

    public function test_a_finished_contract_is_not_ended_early(): void
    {
        $engagement = $this->reached('done', $this->newEngagement(self::SHORT));
        $this->at('2027-01-10 22:00');
        $this->assertTrue(EngagementAccess::canAct($this->pm, $engagement, 'end'));

        $this->at('2027-01-13 09:00');
        $this->assertFalse(EngagementAccess::canAct($this->pm, $engagement, 'end'));
        $this->assertTrue(EngagementAccess::canAct($this->pm, $engagement, 'extend'));
        $this->on($this->pm)->get(route('engagements.show', $engagement))->assertDontSee(route('engagements.end', $engagement), false)->assertSee(route('engagements.extend', $engagement), false);
        // صفحة فُتحت قبل النهاية: يُفتح العقد على حالته، ولا يتغير سجله.
        $this->assertThrows(fn () => EngagementFlow::end($engagement, $this->pm, 'سبب'), EngagementMoved::class);
        $this->assertSame(['finished', null, '2027-01-10'], [EngagementFacts::status($engagement->fresh())['key'], $engagement->fresh()->ended_at, $engagement->fresh()->ends_on->toDateString()]);
        $this->assertNotContains('ended', $this->history($engagement));
    }

    public function test_the_account_stays_open_through_the_promised_day(): void
    {
        $engagement = $this->reached('done', $this->newEngagement(['starts_on' => '2027-01-04']));
        $person = $this->person();
        $this->at('2027-01-12 09:00');
        $engagement = EngagementFlow::end($engagement, $this->pm, 'اتفاق الطرفين');
        $this->assertSame('2027-01-19', EngagementFacts::readableUntil($engagement)->toDateString());

        $this->daily('2027-01-19');
        $this->assertSame(UserStatus::Active, $person->refresh()->status);
        $this->daily('2027-01-20');
        $this->assertSame(UserStatus::Suspended, $person->refresh()->status);
    }

    public function test_the_project_closes_between_two_contracts(): void
    {
        $this->reached('done', $this->newEngagement(self::SHORT));
        $second = $this->reached('done', $this->newEngagement(['starts_on' => '2027-06-01', 'days' => '5']));
        $this->assertSame([true, false], [$this->opensAt('2027-01-10 23:00', $second), $this->opensAt('2027-01-11 00:30', $second)]);
        $this->daily('2027-01-11');
        $member = $this->project->members()->where('user_id', $second->user_id)->sole();
        $this->assertSame([null, '2027-06-01', '2027-06-07'], [$member->stopped_at, $member->starts_on->toDateString(), $member->ends_on->toDateString()]);
        $this->assertSame([false, true], [$this->opensAt('2027-05-31 23:00', $second), $this->opensAt('2027-06-01 00:30', $second)]);
    }

    public function test_the_project_stays_open_between_two_contracts_that_touch(): void
    {
        $this->reached('done', $this->newEngagement(self::SHORT));
        $second = $this->reached('done', $this->newEngagement(['starts_on' => '2027-01-11', 'days' => '5']));
        $this->assertTrue($this->opensAt('2027-01-11 00:30', $second));
        $this->assertSame([true, false], [$this->opensAt('2027-01-17 23:00', $second), $this->opensAt('2027-01-18 00:30', $second)]);
    }

    private function opensAt(string $moment, Engagement $engagement): bool
    {
        $this->at($moment);

        return ProjectAccess::views($engagement->user->fresh(), $this->project->fresh());
    }

    private function daily(string $day): void
    {
        $this->at($day.' 10:05');
        $this->artisan('portal:engagement-reminders')->assertSuccessful();
    }

    private function at(string $moment): void
    {
        $this->travelTo(CarbonImmutable::parse($moment, 'Asia/Riyadh'));
    }
}
