<?php

namespace Tests\Feature\Contracts;

use App\Enums\PortalSystem;
use App\Mail\ContractMail;
use App\Mail\PortalMail;
use App\Mail\ReminderMail;
use App\Models\Contract;
use App\Models\Notice;
use App\Support\Projects\Members;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;

/** اليوم الأول الأحد 3 يناير 2027. الجمعة والسبت إجازة. */
class RemindersTest extends ContractTestCase
{
    public function test_staff_hear_every_working_day_and_clients_every_second_one(): void
    {
        $this->reach('drafting');
        $this->assertSame([], $this->remindOn('2027-01-03'));
        $this->assertSame(['r_drafting '.$this->lawyer->email], $this->remindOn('2027-01-04'));
        $this->assertSame([], $this->remindOn('2027-01-04'));
        $this->assertSame(['r_drafting '.$this->lawyer->email], $this->remindOn('2027-01-05'));

        $this->reach('client_review');
        $this->assertSame(0, $this->contract()->reminders_sent);
        $this->assertSame([], $this->remindOn('2027-01-06'));
        $this->assertSame(['r_client_review '.$this->owner->email], $this->remindOn('2027-01-07'));
        $this->assertSame([], $this->remindOn('2027-01-08'));
        $this->assertSame([], $this->remindOn('2027-01-09'));
        $this->assertSame([], $this->remindOn('2027-01-10'));
        $this->assertSame(['r_client_review '.$this->owner->email], $this->remindOn('2027-01-11'));
    }

    public function test_one_person_gets_one_mail_for_all_contracts(): void
    {
        $this->reach('drafting');
        $this->project = $this->newProject('TESTOFF2');
        $this->reach('drafting');
        $this->assertSame(['many '.$this->lawyer->email], $this->remindOn('2027-01-04'));
        $mail = Mail::sent(ReminderMail::class)->sole();
        $this->assertCount(2, $mail->contracts);
        $mail->assertSeeInHtml('العدد: 2');
        $this->assertSame([1, 1], Contract::pluck('reminders_sent')->all());
    }

    public function test_after_three_reminders_the_manager_is_told_once(): void
    {
        $this->reach('drafting');
        $this->remindOn('2027-01-04');
        $this->remindOn('2027-01-05');
        $this->remindOn('2027-01-06');
        $this->assertSame(['r_drafting '.$this->lawyer->email, 'late '.$this->pm->email], $this->remindOn('2027-01-07'));
        $this->assertSame(['r_drafting '.$this->lawyer->email], $this->remindOn('2027-01-10'));
    }

    public function test_a_late_manager_is_reported_to_the_ceo(): void
    {
        $this->reach('request');

        foreach (['2027-01-04', '2027-01-05', '2027-01-06'] as $day) {
            $this->remindOn($day);
        }

        $this->assertSame(['r_request '.$this->pm->email, 'late '.$this->ceo->email], $this->remindOn('2027-01-07'));
    }

    public function test_late_news_and_reminders_reach_one_person_in_one_mail(): void
    {
        foreach (['TESTOFF2', 'TESTOFF3'] as $code) {
            $this->reach('drafting');
            $this->project = $this->newProject($code);
        }

        $this->reach('request');
        Contract::where('step', 'drafting')->update(['reminders_sent' => 3]);
        $this->assertSame(['many '.$this->lawyer->email, 'mixed '.$this->pm->email], $this->remindOn('2027-01-04'));
        $mail = Mail::sent(ReminderMail::class)->firstWhere('key', 'mixed');
        $this->assertSame([1, 2], [$mail->contracts->count(), $mail->late->count()]);
        $mail->assertSeeInHtml('العدد: 3')->assertSeeInHtml('متأخر: صياغة العقد');
        $this->assertSame(2, Contract::whereNotNull('late_notified_at')->count());
        $this->assertSame(['r_request '.$this->pm->email, 'many '.$this->lawyer->email], $this->remindOn('2027-01-05'));
    }

    public function test_no_one_is_told_that_they_are_late_themselves(): void
    {
        $this->vacate(PortalSystem::Management);
        $this->grant($this->pm, PortalSystem::Management, 'ceo');
        $this->reach('request');
        Contract::query()->update(['reminders_sent' => 3]);
        $this->assertSame(['r_request '.$this->pm->email], $this->remindOn('2027-01-04'));

        $admin = $this->admin();
        $this->assertSame(['r_request '.$this->pm->email, 'late '.$admin->email], $this->remindOn('2027-01-05'));
    }

    public function test_the_manager_hears_at_once_when_no_one_can_act(): void
    {
        $this->reach('client_sign');
        $this->project->members()->where('user_id', $this->contract()->signatory_id)->update(['stopped_at' => now()]);
        $this->assertSame(['nobody '.$this->pm->email], $this->remindOn('2027-01-04'));
        $this->assertSame(['nobody '.$this->pm->email], $this->remindOn('2027-01-05'));
        $this->remindOn('2027-01-06');
        $this->assertSame(['nobody '.$this->pm->email, 'late '.$this->ceo->email], $this->remindOn('2027-01-07'));
    }

    public function test_the_manager_hears_the_moment_a_step_has_no_one(): void
    {
        $this->reach('ceo_approval');
        $this->project->members()->update(['stopped_at' => now()]);
        Mail::fake();
        $this->approve($this->ceo);
        $this->get(route('home'));
        $this->assertSame(['nobody '.$this->pm->email], Mail::sent(ContractMail::class)->map(fn (ContractMail $mail): string => $mail->key.' '.$mail->recipient->email)->all());
    }

    public function test_an_owner_who_did_not_activate_gets_three_different_reminders_then_the_manager_is_told(): void
    {
        $this->owner->forceFill(['status' => 'invited', 'password' => null])->save();
        $sent = [];

        foreach (['2027-01-03', '2027-01-04', '2027-01-05', '2027-01-06', '2027-01-07', '2027-01-10', '2027-01-11', '2027-01-12', '2027-01-13', '2027-01-14', '2027-01-18'] as $day) {
            $sent[$day] = $this->remindOn($day);
        }

        $this->assertSame([
            '2027-01-04' => ['r_activate_1 '.$this->owner->email], '2027-01-06' => ['r_activate_2 '.$this->owner->email],
            '2027-01-10' => ['r_activate_3 '.$this->owner->email], '2027-01-13' => ['late '.$this->pm->email],
        ], array_filter($sent));
        $this->assertSame(0, Notice::where('user_id', $this->owner->id)->count());
    }

    public function test_a_replaced_owner_gets_their_own_three_reminders_and_the_first_gets_no_more(): void
    {
        $this->owner->forceFill(['status' => 'invited', 'password' => null, 'activation_reminders' => 3])->save();
        $this->contract()->update(['reminders_sent' => 5, 'reminded_on' => '2027-01-03', 'late_notified_at' => now()]);
        Members::own($this->project, 'second@example.sa', ['name' => 'خالد'], $this->pm);
        $sent = [];

        foreach (['2027-01-03', '2027-01-04', '2027-01-05', '2027-01-06', '2027-01-07', '2027-01-10', '2027-01-11', '2027-01-12', '2027-01-13', '2027-01-14'] as $day) {
            $sent[$day] = $this->remindOn($day);
        }

        $this->assertSame([
            '2027-01-04' => ['r_activate_1 second@example.sa'], '2027-01-06' => ['r_activate_2 second@example.sa'],
            '2027-01-10' => ['r_activate_3 second@example.sa'], '2027-01-13' => ['late '.$this->pm->email],
        ], array_filter($sent));
    }

    public function test_the_manager_hears_again_when_an_active_owner_is_stopped_after_adding_another(): void
    {
        $this->contract()->update(['reminders_sent' => 5, 'reminded_on' => '2027-01-03', 'late_notified_at' => now()]);
        Members::own($this->project, 'second@example.sa', ['name' => 'خالد'], $this->pm);
        $this->assertSame(5, $this->contract()->reminders_sent);
        Members::stop($this->project->members()->where('user_id', $this->owner->id)->sole(), $this->pm);
        $sent = [];

        foreach (['2027-01-04', '2027-01-05', '2027-01-06', '2027-01-07', '2027-01-10', '2027-01-11', '2027-01-12', '2027-01-13'] as $day) {
            $sent[$day] = $this->remindOn($day);
        }

        $this->assertSame(['late '.$this->pm->email], $sent['2027-01-13']);
        $this->assertCount(4, array_filter($sent));
    }

    public function test_an_owner_of_two_projects_gets_three_activation_reminders_in_all(): void
    {
        $this->owner->forceFill(['status' => 'invited', 'password' => null])->save();
        $this->travelTo(now()->parse('2027-01-04 09:00', 'Asia/Riyadh'));
        $this->newProject('SECONDOF');
        $sent = collect(['2027-01-04', '2027-01-05', '2027-01-06', '2027-01-07', '2027-01-10', '2027-01-11', '2027-01-12', '2027-01-13', '2027-01-14'])
            ->flatMap(fn (string $day): array => $this->remindOn($day))->filter(fn (string $line): bool => str_contains($line, $this->owner->email));

        $this->assertSame(['r_activate_1', 'r_activate_2', 'r_activate_3'], $sent->map(fn (string $line): string => strtok($line, ' '))->values()->all());
    }

    public function test_activation_reminders_stop_once_the_account_is_active(): void
    {
        $this->owner->forceFill(['status' => 'invited', 'password' => null])->save();
        $this->remindOn('2027-01-04');
        $mail = Mail::sent(ContractMail::class)->sole();
        $mail->assertSeeInHtml('يحل محل الرابط السابق')->assertSeeInHtml($mail->activation);
        $this->post($mail->activation, $this->activation())->assertRedirect(route('home'));
        $this->assertSame(['r_details '.$this->owner->email], $this->remindOn('2027-01-06'));
    }

    public function test_an_invited_signatory_gets_a_fresh_activation_link(): void
    {
        $this->reach('client_sign');
        $first = Mail::sent(ContractMail::class)->firstWhere('key', 'sign')->activation;
        $this->assertSame(['r_client_sign signer@example.sa'], $this->remindOn('2027-01-05'));
        $second = Mail::sent(ContractMail::class)->last()->activation;
        $this->assertNotSame($first, $second);
        $this->get($first)->assertDontSee('name="password"', false);
        $this->get($second)->assertOk()->assertSee('name="password"', false);
        $this->post($second, $this->activation())->assertRedirect(route('home'));
        $this->followingRedirects()->get(route('home'))->assertSee(__('guide.mine.contract.client_sign.title'));
    }

    public function test_the_manager_hears_of_a_delay_even_when_the_mails_failed(): void
    {
        $this->reach('drafting');
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        foreach (['2027-01-04', '2027-01-05', '2027-01-06', '2027-01-07'] as $day) {
            Mail::swap(new MailManager($this->app));
            $this->travelTo(now()->parse($day.' 10:00', 'Asia/Riyadh'));
            $this->artisan('portal:contract-reminders')->assertSuccessful();
        }

        // خبر التأخر نفسه لم يصل، فيُعاد في اليوم التالي.
        $this->assertSame([4, null], [$this->contract()->reminders_sent, $this->contract()->late_notified_at]);
        $this->assertSame(['r_drafting '.$this->lawyer->email, 'late '.$this->pm->email], $this->remindOn('2027-01-10'));
    }

    /**
     * @return list<string> الرسائل التي خرجت في هذا اليوم
     */
    private function remindOn(string $day): array
    {
        $this->travelTo(now()->parse($day.' 10:00', 'Asia/Riyadh'));
        Mail::fake();
        $this->artisan('portal:contract-reminders')->assertSuccessful();

        return Mail::sent(ContractMail::class)->concat(Mail::sent(ReminderMail::class))
            ->map(fn (PortalMail $mail): string => $mail->key.' '.$mail->recipient->email)->values()->all();
    }
}
