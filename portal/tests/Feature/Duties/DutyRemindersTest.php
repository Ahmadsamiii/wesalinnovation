<?php

namespace Tests\Feature\Duties;

use App\Enums\PortalSystem;
use App\Mail\DutyMail;
use App\Models\Notice;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Duties\DutyReminders;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;

/** التذكير قبل الموعد وعند التأخر: مرة لكل مرحلة، ولقاعدة راجعها المختص وحدها. */
class DutyRemindersTest extends DutiesTestCase
{
    /** @var array<string, User> */
    private array $people;

    protected function setUp(): void
    {
        parent::setUp();
        $this->people = $this->people();
        $this->companyFacts();
        // تأمين الموظفين: موعده 15 يناير، وعلى الموارد البشرية.
        $this->rule('insurance')->update(['reviewed_on' => '2027-01-02']);
    }

    private function remind(): void
    {
        $this->artisan('portal:duty-reminders')->assertSuccessful();
    }

    /** @return list<DutyMail> */
    private function sent(?string $key = null): array
    {
        return Mail::sent(DutyMail::class)->filter(fn (DutyMail $mail): bool => $key === null || $mail->key === $key)->values()->all();
    }

    public function test_the_stage_is_the_nearest_mark_not_yet_passed(): void
    {
        foreach ([40 => null, 31 => null, 30 => 'd30', 12 => 'd30', 8 => 'd30', 7 => 'd7', 2 => 'd7', 1 => 'd1', 0 => 'd1', -1 => 'late', -30 => 'late'] as $days => $stage) {
            $this->assertSame($stage, DutyReminders::stage($days), (string) $days);
        }
    }

    public function test_each_stage_is_sent_once_to_the_owner(): void
    {
        $this->remind();
        $this->assertCount(1, $this->sent('before'));
        $this->assertTrue(Mail::sent(DutyMail::class)->first()->hasTo($this->people['hr']->inbox()));

        // تشغيل ثانٍ في اليوم نفسه وفي اليوم التالي لا يكرر شيئًا.
        $this->remind();
        $this->travel(1)->days();
        $this->remind();
        $this->assertCount(1, $this->sent());

        // اقتراب المرحلة التالية: 7 أيام ثم يوم واحد.
        $this->travelTo(now()->parse('2027-01-08 10:00', 'Asia/Riyadh'));
        $this->remind();
        $this->remind();
        $this->assertCount(2, $this->sent());
        $this->travelTo(now()->parse('2027-01-14 10:00', 'Asia/Riyadh'));
        $this->remind();
        $this->assertCount(1, $this->sent('last'));
        $this->assertCount(3, $this->sent());
    }

    public function test_lateness_is_told_once_to_the_owner_and_to_the_ceo(): void
    {
        $this->travelTo(now()->parse('2027-01-17 10:00', 'Asia/Riyadh'));
        $this->remind();
        $this->remind();
        $this->travel(1)->days();
        $this->remind();

        $late = $this->sent('late');
        $this->assertCount(1, $late);
        $this->assertTrue($late[0]->hasTo($this->people['hr']->inbox()));
        $ceo = $this->sent('late_ceo');
        $this->assertCount(1, $ceo);
        $this->assertTrue($ceo[0]->hasTo($this->people['ceo']->inbox()));
    }

    public function test_the_ceo_is_not_told_twice_when_the_ceo_owns_the_duty(): void
    {
        $this->rule('insurance')->update(['reviewed_on' => null]);
        $this->rule('assembly')->update(['reviewed_on' => '2027-01-02']);
        $this->travelTo(now()->parse('2027-07-01 10:00', 'Asia/Riyadh'));
        $this->remind();

        $this->assertCount(1, $this->sent());
        $this->assertSame('late', $this->sent()[0]->key);
    }

    public function test_no_reminder_goes_for_a_rule_a_specialist_has_not_reviewed(): void
    {
        $this->rule('insurance')->update(['reviewed_on' => null]);
        $this->remind();

        $this->assertSame([], $this->sent());
        $this->assertSame(0, Notice::count());
    }

    public function test_no_reminder_for_done_or_stopped_duties(): void
    {
        $this->duty('insurance')->update(['done_at' => now(), 'done_by' => $this->admin->id]);
        $this->remind();
        $this->assertSame([], $this->sent());

        $this->duty('insurance')->update(['done_at' => null]);
        $this->rule('insurance')->update(['active' => false]);
        $this->remind();
        $this->assertSame([], $this->sent());
    }

    public function test_a_duty_with_no_holder_goes_to_the_system_admin(): void
    {
        RoleAssignment::where('user_id', $this->people['hr']->id)->delete();
        $this->remind();

        $this->assertCount(1, $this->sent());
        $this->assertTrue($this->sent()[0]->hasTo($this->admin->inbox()));
    }

    public function test_the_reminder_also_reaches_the_notice_centre_once_with_a_link_to_the_duty(): void
    {
        $this->remind();
        $this->remind();

        $notice = Notice::where('user_id', $this->people['hr']->id)->sole();
        $this->assertSame('duty', $notice->kind);
        $this->assertSame(route('duties.show', $this->duty('insurance')->id, false), $notice->path);
        $this->assertStringContainsString('duty-', (string) $notice->once);
        $this->signedIn($this->people['hr'])->get(route('notices.index'))->assertOk()->assertSee(__('duties.title'));
    }

    public function test_it_is_copied_to_the_company_follower_through_the_usual_mechanism(): void
    {
        config(['portal.copy_to' => 'copy@wesalinnovation.sa']);
        $this->remind();

        $this->assertTrue($this->sent()[0]->hasCc('copy@wesalinnovation.sa'));
        $this->assertTrue($this->sent()[0]->copied());
    }

    public function test_the_command_runs_every_day_after_the_contract_reminders(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'portal:duty-reminders'));

        $this->assertNotNull($event);
        $this->assertSame('10 10 * * *', $event->expression);
        $this->assertSame('Asia/Riyadh', (string) $event->timezone);
    }

    public function test_the_command_builds_the_dates_before_it_reminds(): void
    {
        $this->assertSame(PortalSystem::Hr, $this->rule('insurance')->owner->roles()[0][0]);
        $this->rule('insurance')->occurrences()->delete();

        $this->remind();

        $this->assertGreaterThan(0, $this->rule('insurance')->occurrences()->count());
    }
}
