<?php

namespace Tests\Feature\Intake;

use App\Enums\MessageChannel;
use App\Enums\UserStatus;
use App\Mail\ProjectNoticeMail;
use App\Models\Holiday;
use App\Models\Project;
use App\Models\ProjectGate;
use App\Models\User;
use App\Support\Projects\Gates;
use App\Support\Projects\ReplyWindow;
use App\Support\Templates\Switches;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

class ReplyWindowTest extends IntakeTestCase
{
    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        // الأربعاء، فتمر المهلة بعطلة الأسبوع: الخميس والأحد والاثنين.
        $this->at('2027-01-06 10:00');
        $this->offer(['gates' => [['code' => 'G1', 'name' => 'اعتماد التصميم', 'name_en' => 'Design approval', 'day' => 1, 'phase' => null, 'criteria' => 'معيار', 'criteria_en' => 'Criteria']]]);
        $this->deliver($this->payload())->assertCreated();
        $this->project = Project::sole();
        $this->owner = User::where('email', 'owner@example.org')->sole();
        $this->owner->forceFill(['status' => UserStatus::Active, 'password' => 'a-test-password'])->save();
        $this->project->update(['status' => 'contract_signed']);
        $this->signedIn($this->manager)->post(route('projects.kickoff', $this->project), ['date' => '2027-01-06']);
        $this->post(route('projects.gates.open', [$this->project, $this->gate()->id]))->assertRedirect();
    }

    private function at(string $time): void
    {
        $this->travelTo(Carbon::parse($time, 'Asia/Riyadh'));
    }

    private function gate(): ProjectGate
    {
        return ProjectGate::where('code', 'G1')->sole();
    }

    private function window(): ReplyWindow
    {
        return ReplyWindow::of($this->project->fresh(), $this->gate());
    }

    /** يمر الجدول كل ساعة بين وقتين، ثم تُعاد مواعيد ما أُرسل. */
    private function hourly(string $from, string $to): void
    {
        for ($time = Carbon::parse($from, 'Asia/Riyadh'); $time <= Carbon::parse($to, 'Asia/Riyadh'); $time = $time->copy()->addHour()) {
            $this->travelTo($time);
            $this->artisan('portal:gates')->assertSuccessful();
        }
    }

    private function sent(string $key): int
    {
        return Mail::sent(ProjectNoticeMail::class, fn (ProjectNoticeMail $mail) => $mail->key === $key && $mail->hasTo('owner@example.org'))->count();
    }

    private function page(string $name, User $user, string $locale = 'ar'): string
    {
        $user->forceFill(['locale' => $locale])->save();

        return $this->signedIn($user)->withUnencryptedCookie('portal_locale', $locale)->get(route($name, $this->project))->assertOk()->getContent();
    }

    /** الصمت لا يُحتسب موافقة على من لم يصله خبر الفتح، ولو أوقفته الشركة بنفسها. */
    public function test_a_point_whose_mail_and_notice_are_stopped_is_never_approved_by_silence(): void
    {
        foreach ([MessageChannel::Mail, MessageChannel::Notice] as $channel) {
            Switches::set($this->manager, $channel, 'project.gate_opened', false);
        }

        Gates::announce($this->project, $this->gate());
        $this->assertSame([null, null], [$this->gate()->notified_at, $this->gate()->notified_to]);
        $this->at('2027-02-01 10:00');
        $this->artisan('portal:gates')->assertSuccessful();
        $this->assertSame('open', $this->gate()->status);

        // يعود الإشعار وحده، فيصل الخبر وتبدأ المهلة من يومه.
        Switches::set($this->manager, MessageChannel::Notice, 'project.gate_opened', true);
        $this->artisan('portal:gates')->assertSuccessful();
        $this->assertSame([$this->owner->id], $this->gate()->notified_to);
        $this->assertGreaterThan('2027-02-01', $this->gate()->due_on->toDateString());
    }

    public function test_the_clock_runs_to_the_end_of_the_last_day_and_days_off_are_named(): void
    {
        $window = $this->window();

        $this->assertSame(['open', 3, 2], [$window->state, $window->left, $window->off]);
        $this->assertSame('2027-01-12T00:00:00+03:00', $window->endsAt()->toIso8601String());
        $this->assertSame(['days' => 5, 'hours' => 14, 'minutes' => 0, 'seconds' => 0], $window->clock());
        $this->assertSame(['2027-01-07', '2027-01-10', '2027-01-11'], array_map(fn (array $day) => $day['date']->toDateString(), $window->days()));
    }

    public function test_the_three_days_fill_as_they_pass(): void
    {
        $this->at('2027-01-10 12:00');
        $window = $this->window();

        $this->assertSame(['open', 1, 0], [$window->state, $window->left, $window->off]);
        $this->assertSame([['done', 100], ['now', 50], ['next', 0]], array_map(fn (array $day) => [$day['state'], $day['passed']], $window->days()));
    }

    public function test_the_last_day_and_the_passed_window(): void
    {
        $this->at('2027-01-11 23:59');
        $this->assertSame('last', $this->window()->state);
        $this->assertSame(['days' => 0, 'hours' => 0, 'minutes' => 1, 'seconds' => 0], $this->window()->clock());

        $this->at('2027-01-12 00:00');
        $this->assertSame('passed', $this->window()->state);
        $this->assertSame(0, array_sum($this->window()->clock()));
        $page = $this->page('projects.approvals', $this->owner);
        $this->assertStringContainsString(__('projects.window.rule_passed'), $page);
        $this->assertStringNotContainsString('class="cd-timer"', $page);
    }

    public function test_no_clock_runs_before_the_owner_is_told(): void
    {
        $this->gate()->update(['notified_at' => null, 'notified_to' => null]);
        $page = $this->page('projects.approvals', $this->owner);

        $this->assertStringContainsString(__('projects.window.rule_unsent'), $page);
        $this->assertStringNotContainsString('data-ends', $page);
    }

    public function test_the_owner_sees_the_full_countdown_and_others_the_small_one(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $page = $this->page('projects.show', $this->owner, $locale);
            $this->assertStringContainsString('class="countdown open"', $page);
            $this->assertStringContainsString(__('projects.window.open_page', locale: $locale), $page);
            $this->assertStringContainsString(route('projects.approvals', $this->project), $page);
            $this->assertMatchesRegularExpression('/class="cd-timer" role="timer" aria-live="off"/', $page);
            $this->assertStringContainsString('css/countdown.css', $page);

            $this->assertStringContainsString('class="countdown small open"', $this->page('projects.show', $this->manager, $locale));
            $this->assertStringContainsString('class="countdown small open"', $this->page('projects.approvals', $this->manager, $locale));
        }
    }

    public function test_the_english_countdown_has_no_arabic(): void
    {
        app()->setLocale('en');
        foreach (['2027-01-06 10:00', '2027-01-10 10:00', '2027-01-11 10:00', '2027-01-12 00:10'] as $time) {
            $this->at($time);
            $html = $this->blade('<x-countdown :window="$window" />', ['window' => $this->window()]);
            $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', (string) $html);
            $this->assertStringNotContainsString('projects.window', (string) $html);
            $this->assertStringNotContainsString('style=', (string) $html, 'the page policy refuses inline styles');
        }
    }

    public function test_two_reminders_reach_the_owner_in_working_hours_and_once_each(): void
    {
        $this->hourly('2027-01-06 11:00', '2027-01-10 08:00');
        $this->assertSame([0, 0], [$this->sent('gate_reminder'), $this->sent('gate_last')]);

        $this->hourly('2027-01-10 09:00', '2027-01-10 09:00');
        $this->assertSame(1, $this->sent('gate_reminder'));

        $this->hourly('2027-01-10 10:00', '2027-01-11 08:00');
        $this->assertSame([1, 0], [$this->sent('gate_reminder'), $this->sent('gate_last')]);

        $this->hourly('2027-01-11 09:00', '2027-01-11 23:00');
        $this->assertSame([1, 1], [$this->sent('gate_reminder'), $this->sent('gate_last')]);
        $this->assertSame('open', $this->gate()->status);
    }

    public function test_a_late_opening_mail_shows_the_window_that_starts_with_it(): void
    {
        $this->at('2027-01-11 10:00');
        $gate = $this->gate();
        $this->assertSame('2027-01-11', $gate->due_on->toDateString());
        Mail::fake();
        Gates::announce($this->project->fresh(), $gate);

        $this->assertSame('2027-01-14', $this->gate()->due_on->toDateString());
        Mail::assertSent(ProjectNoticeMail::class, fn (ProjectNoticeMail $mail): bool => $mail->key === 'gate_opened' && $mail->item->due_on->toDateString() === '2027-01-14');
    }

    public function test_a_decided_gate_gets_no_reminder(): void
    {
        $this->signedIn($this->owner)->post(route('projects.gates.decide', [$this->project, $this->gate()->id]), ['decision' => 'approved']);
        $this->hourly('2027-01-10 09:00', '2027-01-11 12:00');

        $this->assertSame([0, 0], [$this->sent('gate_reminder'), $this->sent('gate_last')]);
    }

    public function test_a_moved_deadline_gets_its_own_reminders_and_an_unchanged_one_does_not(): void
    {
        $this->hourly('2027-01-10 09:00', '2027-01-10 09:00');
        Gates::reschedule();
        $this->assertNotNull($this->gate()->reminded_at);

        Holiday::create(['date' => '2027-01-11', 'name' => 'x']);
        Gates::reschedule();
        $this->assertSame('2027-01-12', $this->gate()->due_on->toDateString());
        $this->assertNull($this->gate()->reminded_at);

        $this->hourly('2027-01-12 08:00', '2027-01-12 10:00');
        $this->assertSame(1, $this->sent('gate_last'));
    }

    public function test_the_mails_carry_the_window_and_the_button_to_the_approvals_page(): void
    {
        foreach (['gate_opened' => ['2027-01-06 10:00', 3], 'gate_reminder' => ['2027-01-10 09:00', 1], 'gate_last' => ['2027-01-11 09:00', 0]] as $key => [$time, $left]) {
            $this->at($time);
            foreach (['ar', 'en'] as $locale) {
                app()->setLocale($locale);
                $head = $left > 0 ? trans_choice('projects.window.left', $left, ['days' => $left]) : __('projects.window.last');
                $mail = (new ProjectNoticeMail($this->project, $key, $this->gate()))->greet($this->owner);
                foreach ([$head, __('projects.window.open_page'), route('projects.approvals', $this->project), __('projects.window.rule')] as $text) {
                    $mail->assertSeeInHtml($text);
                    $mail->assertSeeInText($text);
                }
                $this->assertSame(__('projects.window.open_page'), $mail->notice()['action']);
            }
        }
    }

    public function test_other_mails_have_no_window(): void
    {
        $mail = new ProjectNoticeMail($this->project, 'gate_approved', $this->gate());

        $mail->assertDontSeeInHtml(__('projects.window.rule'));
        $mail->assertSeeInHtml(__('projects.notify.open'));
    }
}
