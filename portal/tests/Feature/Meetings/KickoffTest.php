<?php

namespace Tests\Feature\Meetings;

use App\Enums\PortalSystem;
use App\Mail\MeetingMail;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\User;
use App\Support\Greeting;
use App\Support\Meetings\Booking;
use App\Support\Meetings\MeetingOffer;
use App\Support\Meetings\Reminders;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use ReflectionMethod;

/** اجتماع الانطلاق: من الأحد إلى الخميس بين 9:00ص و5:00م، ويثبّت موعد انطلاق المشروع. */
class KickoffTest extends MeetingTestCase
{
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::create([
            'client_id' => Client::create(['name' => 'جهة تجريبية', 'name_en' => 'Sample organisation'])->id, 'manager_id' => $this->manager->id,
            'offer_code' => 'TESTOFFR', 'name' => 'منصة تجريبية', 'name_en' => 'Sample platform', 'status' => 'contract_signed',
            'manager_name' => 'مدير تجريبي', 'manager_phone' => '0500000000', 'total_halalas' => 30000, 'duration_days' => 10,
        ]);
    }

    private function url(array $choice = []): string
    {
        return MeetingOffer::url('TESTOFFR', 'kickoff').($choice === [] ? '' : '&'.http_build_query($choice));
    }

    public function test_the_page_offers_working_hours_only(): void
    {
        $page = $this->get($this->url(['day' => self::MONDAY]))->assertOk()->assertSee('تحديد موعد اجتماع الانطلاق')->assertSee('>9:00ص - 10:00ص</a>', false)->assertSee('>4:00م - 5:00م</a>', false);

        $page->assertDontSee('>5:00م - 6:00م</a>', false)->assertDontSee('>8:00م - 9:00م</a>', false);
        $this->get($this->link(['day' => self::MONDAY]))->assertOk()->assertSee('>8:00م - 9:00م</a>', false);
    }

    public function test_the_chosen_time_becomes_the_kickoff_date(): void
    {
        $this->post($this->url(), ['day' => self::MONDAY, 'time' => 10, 'name' => 'سلمى التجريبية', 'email' => 'owner@example.org'])->assertRedirect();

        $meeting = Meeting::current('TESTOFFR', 'kickoff');
        $this->assertSame('kickoff', $meeting->kind);
        $this->assertSame('in_progress', $this->project->fresh()->status);
        $this->assertSame(self::MONDAY, $this->project->fresh()->kickoff_date->toDateString());
        $event = $this->project->events()->where('type', 'kickoff_set')->sole();
        $this->assertNull($event->user_id);
        $this->assertSame(10, $event->meta['hour']);
        Mail::assertQueuedCount(0);

        $this->get($this->url())->assertOk()->assertSee('تم تأكيد موعد اجتماع الانطلاق');
        $this->assertNull(Meeting::current('TESTOFFR'));
    }

    public function test_the_kickoff_confirmation_reaches_the_manager_and_the_ceo_without_the_contact_details(): void
    {
        $ceo = User::factory()->create(['email' => 'ceo@example.test', 'name' => 'مديرة تجريبية']);
        $this->grant($ceo, PortalSystem::Management, 'ceo');

        $this->post($this->url(), ['day' => self::MONDAY, 'time' => 10, 'name' => 'سلمى التجريبية', 'email' => 'owner@example.org', 'phone' => '0511111111'])->assertRedirect();
        (new DeferredCallbackCollection)->invoke();

        $line = 'تم تأكيد موعد <b>اجتماع الانطلاق</b> لمشروع منصة تجريبية.';
        $calendar = fn (MeetingMail $mail): bool => str_starts_with($mail->content()->with['actionUrl'], 'https://calendar.google.com/')
            && $mail->content()->with['actionLabel'] === 'حفظ الموعد في التقويم';

        $mails = Mail::sent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->forManager);
        $this->assertSame([$this->manager->email, 'ceo@example.test'], $mails->map(fn (MeetingMail $mail): string => $mail->recipient->email)->values()->all());

        foreach ($mails as $mail) {
            $body = $mail->content()->with;
            $this->assertSame([$line], $body['lines']);
            $this->assertTrue($calendar($mail));
            $this->assertCount(1, $body['after']);
        }

        $facts = fn (MeetingMail $mail): array => array_column($mail->content()->with['facts'], 0);
        $this->assertContains(__('meetings.fact.email'), $facts($mails->first()));
        $this->assertNotContains(__('meetings.fact.email'), $facts($mails->last()));
        $this->assertNotContains(__('meetings.fact.phone'), $facts($mails->last()));

        $guest = Mail::sent(MeetingMail::class, fn (MeetingMail $mail): bool => ! $mail->forManager)->sole();
        $this->assertSame([$line], $guest->content()->with['lines']);
        $this->assertTrue($calendar($guest));
    }

    public function test_after_working_hours_or_on_a_weekend_is_refused(): void
    {
        $this->post($this->url(), ['day' => self::MONDAY, 'time' => 17, 'name' => 'سلمى التجريبية', 'email' => 'owner@example.org'])->assertSessionHas('error');
        $this->post($this->url(), ['day' => '2027-01-08', 'time' => 10, 'name' => 'سلمى التجريبية', 'email' => 'owner@example.org'])->assertSessionHas('error');

        $this->assertSame(0, Meeting::count());
        $this->assertNull($this->project->fresh()->kickoff_date);
    }

    public function test_the_offer_meeting_and_the_kickoff_meeting_are_separate(): void
    {
        $this->book(self::MONDAY, 11)->assertSessionHasNoErrors();
        $this->post($this->url(), ['day' => self::MONDAY, 'time' => 10, 'name' => 'سلمى التجريبية', 'email' => 'owner@example.org']);

        $this->assertSame(11, Meeting::current('TESTOFFR')->start()->hour);
        $this->assertSame(10, Meeting::current('TESTOFFR', 'kickoff')->start()->hour);
    }

    public function test_cancelling_asks_for_a_new_date(): void
    {
        $this->post($this->url(), ['day' => self::MONDAY, 'time' => 10, 'name' => 'سلمى التجريبية', 'email' => 'owner@example.org']);

        Booking::cancel(Meeting::current('TESTOFFR', 'kickoff'), $this->manager);

        $this->assertNull($this->project->fresh()->kickoff_date);
        $this->assertSame('contract_signed', $this->project->fresh()->status);
        Mail::assertSent(MeetingMail::class);
    }

    public function test_the_link_closes_when_the_project_is_not_ready(): void
    {
        $this->project->update(['status' => 'awaiting_contract']);

        $this->get($this->url())->assertForbidden();
        $this->post($this->url(), ['day' => self::MONDAY, 'time' => 10, 'name' => 'سلمى التجريبية', 'email' => 'owner@example.org'])->assertForbidden();
        $this->get('/kickoff/TESTOFFR')->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function bookKickoff(array $changes = []): TestResponse
    {
        return $this->post($this->url(), $changes + ['day' => self::MONDAY, 'time' => 10, 'name' => 'سلمى التجريبية', 'email' => 'owner@example.org']);
    }

    private function flushMail(): void
    {
        app(DeferredCallbackCollection::class)->invoke();
    }

    public function test_the_form_is_exempt_from_the_csrf_check_like_the_offer_page(): void
    {
        $check = new ReflectionMethod(PreventRequestForgery::class, 'inExceptArray');

        foreach (['/kickoff/TESTOFFR', '/meet/TESTOFFR'] as $path) {
            $this->assertTrue($check->invoke(app(PreventRequestForgery::class), Request::create($path, 'POST')), $path);
        }
    }

    public function test_the_confirmation_button_saves_the_meeting_to_the_calendar(): void
    {
        $this->bookKickoff();

        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => ! $mail->forManager && ! $mail->invited && str_starts_with($mail->content()->with['actionUrl'], 'https://calendar.google.com/'));
    }

    public function test_invited_people_get_the_invitation_and_the_calendar_not_the_change_link(): void
    {
        $this->bookKickoff(['guests' => [['name' => 'خالد المدعو', 'email' => 'Guest.One@Example.org'], 9 => ['name' => 'x', 'email' => 'y']]]);

        $meeting = Meeting::current('TESTOFFR', 'kickoff');
        $this->assertSame([['name' => 'خالد المدعو', 'email' => 'guest.one@example.org']], $meeting->guests);
        Mail::assertSent(MeetingMail::class, function (MeetingMail $mail): bool {
            $url = $mail->content()->with['actionUrl'];

            return $mail->invited && $mail->hasTo('guest.one@example.org') && str_starts_with($url, 'https://calendar.google.com/') && ! str_contains($url, 'signature');
        });
        $this->get($this->url())->assertSee('عدد المدعوين: 1');
    }

    public function test_the_invitees_must_be_complete_distinct_and_not_the_booker(): void
    {
        $this->bookKickoff(['guests' => [['name' => 'خالد', 'email' => '']]])->assertSessionHasErrors('guests.0.email');
        $this->bookKickoff(['guests' => [['name' => 'خالد', 'email' => 'OWNER@example.org']]])->assertSessionHasErrors('guests.0.email');
        $this->bookKickoff(['guests' => [['name' => 'أ', 'email' => 'not-an-email']]])->assertSessionHasErrors('guests.0.email');
        $this->assertSame(0, Meeting::count());

        // الحجز يقبل عدة مدعوين، بلا فراغ بين صفوفهم.
        $this->bookKickoff(['guests' => [['name' => 'أ', 'email' => 'a@example.org'], 4 => ['name' => 'ب', 'email' => 'b@example.org']]])->assertSessionHasNoErrors();
        $this->assertSame(['a@example.org', 'b@example.org'], array_column(Meeting::current('TESTOFFR', 'kickoff')->guests, 'email'));
    }

    public function test_the_invitees_typed_before_a_failed_booking_come_back_on_the_page(): void
    {
        $this->bookKickoff(['guests' => [['name' => 'خالد المدعو', 'email' => 'guest.one@example.org'], ['name' => 'نورة', 'email' => 'broken']]])->assertSessionHasErrors('guests.1.email');

        $this->get($this->url(['day' => self::MONDAY, 'time' => 10]))->assertOk()->assertSee('خالد المدعو')->assertSee('name="guests[0][email]"', false)
            ->assertSee('value="broken"', false)->assertSee('name="guests[2][name]"', false);
    }

    public function test_the_offer_meeting_has_no_invitees(): void
    {
        $this->book(self::MONDAY, 10, ['guests' => [['name' => 'خالد', 'email' => 'g@example.org']]])->assertSessionHasNoErrors();

        $this->assertSame([], Meeting::current('TESTOFFR')->guests);
    }

    public function test_the_reminders_come_on_the_morning_and_an_hour_before(): void
    {
        $this->bookKickoff(['guests' => [['name' => 'خالد المدعو', 'email' => 'guest.one@example.org']]]);
        $sent = fn (string $event): int => Mail::sent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->event === $event)->count();

        $this->travelTo('2027-01-04 03:30:00');
        $this->assertSame(0, Reminders::run());

        $this->travelTo('2027-01-04 04:05:00');
        $this->assertSame(2, Reminders::run());
        $this->assertSame(0, Reminders::run());

        $this->travelTo('2027-01-04 05:56:00');
        $this->assertSame(2, Reminders::run());
        $this->assertSame(0, Reminders::run());
        $this->flushMail();

        $this->assertSame(2, $sent('morning'));
        $this->assertSame(2, $sent('hour'));
        Mail::assertNotSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->forManager && in_array($mail->event, ['morning', 'hour'], true));
    }

    public function test_a_booking_made_close_to_the_time_gets_no_reminder_beside_the_confirmation(): void
    {
        $this->travelTo('2027-01-04 05:00:00');
        $this->bookKickoff(['time' => 9]);

        $this->travelTo('2027-01-04 05:45:00');
        $this->assertSame(0, Reminders::run());
    }

    public function test_moving_the_meeting_brings_the_reminders_back(): void
    {
        $this->bookKickoff();
        $this->travelTo('2027-01-04 05:56:00');
        Reminders::run();
        $this->assertNotNull(Meeting::current('TESTOFFR', 'kickoff')->remind_hour_at);

        $this->travelTo('2027-01-04 06:10:00');
        $this->post($this->url(['change' => 1]), ['day' => '2027-01-05', 'time' => 10, 'name' => 'سلمى التجريبية', 'email' => 'owner@example.org']);

        $this->assertNull(Meeting::current('TESTOFFR', 'kickoff')->remind_hour_at);
    }

    public function test_cancel_then_rebook_keeps_the_new_date(): void
    {
        $this->bookKickoff();
        Booking::cancel(Meeting::current('TESTOFFR', 'kickoff'), $this->manager);
        $this->bookKickoff(['time' => 11]);

        $this->assertSame(self::MONDAY, $this->project->fresh()->kickoff_date->toDateString());
        $this->assertSame('in_progress', $this->project->fresh()->status);
    }

    public function test_a_manager_date_is_not_replaced_from_the_link(): void
    {
        $this->project->update(['kickoff_date' => '2027-01-10', 'status' => 'in_progress']);

        $this->get($this->url())->assertForbidden();
    }

    public function test_the_link_closes_when_a_gate_is_opened(): void
    {
        $this->project->gates()->create(['code' => 'G1', 'name' => 'الانطلاق', 'name_en' => 'Kickoff', 'phase_position' => 1, 'working_day' => 1, 'criteria' => 'اعتماد النطاق', 'criteria_en' => 'Scope approved', 'opened_at' => now()]);

        $this->get($this->url())->assertForbidden();
        $this->bookKickoff()->assertForbidden();
    }

    public function test_a_data_fix_does_not_mail_the_invitees_again_and_a_removed_one_is_told(): void
    {
        $guest = ['name' => 'خالد', 'email' => 'one@example.org'];
        $this->bookKickoff(['guests' => [$guest]]);
        Mail::fake();

        // تصحيح اسم الحاجز والمدعو نفسه: لا يصل المدعو شيء.
        $this->post($this->url(['change' => 1]), ['day' => self::MONDAY, 'time' => 10, 'name' => 'سلمى الجديدة', 'email' => 'owner@example.org', 'guests' => [$guest]]);
        $this->flushMail();
        Mail::assertNotSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('one@example.org'));

        // استبدال المدعو: يُدعى الجديد ويُخبر القديم بالإلغاء.
        $this->post($this->url(['change' => 1]), ['day' => self::MONDAY, 'time' => 10, 'name' => 'سلمى الجديدة', 'email' => 'owner@example.org', 'guests' => [['name' => 'فهد', 'email' => 'three@example.org']]]);
        $this->flushMail();
        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('three@example.org') && $mail->event === 'booked');
        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('one@example.org') && $mail->event === 'cancelled' && $mail->invited);
    }

    public function test_cancelling_forgets_the_invitees_after_telling_them(): void
    {
        $this->bookKickoff(['guests' => [['name' => 'خالد', 'email' => 'one@example.org']]]);
        $meeting = Meeting::current('TESTOFFR', 'kickoff');

        Booking::cancel($meeting, $this->manager);
        $this->flushMail();

        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('one@example.org') && $mail->event === 'cancelled');
        $this->assertNull(Meeting::find($meeting->id)->guests);
    }

    public function test_names_cannot_carry_links_or_direction_marks(): void
    {
        foreach (['evil.com', 'a/b', "x\u{202E}y", 'a@b'] as $name) {
            $this->bookKickoff(['guests' => [['name' => $name, 'email' => 'one@example.org']]])->assertSessionHasErrors('guests.0.name');
        }

        $this->bookKickoff(['name' => 'م. سلمى التجريبية', 'guests' => [['name' => 'نورة بنت خالد', 'email' => 'one@example.org']]])->assertSessionHasNoErrors();
    }

    public function test_the_hour_reminder_is_not_lost_to_the_morning_claim_and_comes_only_in_time(): void
    {
        $this->bookKickoff();

        $this->travelTo('2027-01-04 04:20:00');
        Reminders::run();
        $this->travelTo('2027-01-04 05:56:00');
        $this->assertSame(1, Reminders::run());
    }

    public function test_a_late_scheduler_skips_the_hour_reminder_and_the_stale_one_after_a_move(): void
    {
        $this->bookKickoff();
        $this->travelTo('2027-01-04 06:30:00');
        $this->assertSame(0, Reminders::run());

        $this->travelTo('2027-01-04 03:00:00');
        $this->post($this->url(['change' => 1]), ['day' => '2027-01-05', 'time' => 9, 'name' => 'سلمى التجريبية', 'email' => 'owner@example.org']);
        $this->travelTo('2027-01-04 04:10:00');
        $this->assertSame(0, Reminders::run());
    }

    public function test_the_manager_invites_someone_to_the_kickoff_meeting(): void
    {
        $this->bookKickoff();
        $meeting = Meeting::current('TESTOFFR', 'kickoff');
        Mail::fake();

        $this->signedIn($this->manager)->post(route('meetings.invite', $meeting->id), ['name' => 'خالد المدعو', 'email' => 'Friend@Example.org'])->assertSessionHas('notice');
        $this->signedIn($this->manager)->post(route('meetings.invite', $meeting->id), ['name' => 'خالد المدعو', 'email' => 'friend@example.org'])->assertSessionHas('error');
        $this->signedIn($this->manager)->post(route('meetings.invite', $meeting->id), ['name' => 'سلمى', 'email' => 'OWNER@example.org'])->assertSessionHas('error');
        $this->flushMail();

        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('friend@example.org') && $mail->invited && $mail->invitedBy === Greeting::titled($this->manager));
        Mail::assertSentCount(1);
        $this->assertSame('friend@example.org', Meeting::find($meeting->id)->guests[0]['email']);
    }

    public function test_only_the_managers_of_the_meeting_can_invite_and_only_to_a_kickoff(): void
    {
        $this->bookKickoff();
        $meeting = Meeting::current('TESTOFFR', 'kickoff');
        $other = User::factory()->create();

        $this->signedIn($other)->post(route('meetings.invite', $meeting->id), ['name' => 'خالد', 'email' => 'a@example.org'])->assertForbidden();
        $this->book(self::MONDAY, 12)->assertSessionHasNoErrors();
        $this->signedIn($this->manager)->post(route('meetings.invite', Meeting::current('TESTOFFR')->id), ['name' => 'خالد', 'email' => 'a@example.org'])->assertForbidden();
    }

    public function test_the_reminder_to_the_organisation_carries_the_platform_link_but_not_the_invitees(): void
    {
        $this->bookKickoff(['guests' => [['name' => 'خالد', 'email' => 'one@example.org']]]);
        $this->travelTo('2027-01-04 04:05:00');
        Reminders::run();
        $this->flushMail();

        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('owner@example.org') && $mail->event === 'morning'
            && str_contains($mail->render(), route('login')) && str_contains($mail->render(), 'الدخول إلى المنصة'));
        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('one@example.org') && $mail->event === 'morning' && ! str_contains($mail->render(), route('login')));
    }

    public function test_the_kickoff_mails_name_the_project(): void
    {
        $this->bookKickoff(['guests' => [['name' => 'خالد', 'email' => 'one@example.org']]]);

        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('owner@example.org') && str_contains($mail->envelope()->subject, 'تم تأكيد موعد اجتماع انطلاق مشروع منصة تجريبية'));
        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('one@example.org') && str_contains($mail->render(), 'يدعوك سلمى التجريبية لحضور اجتماع انطلاق مشروع'));
    }

    public function test_the_owner_invites_from_the_meeting_page_and_the_invitee_survives_a_move(): void
    {
        $this->bookKickoff()->assertSessionHasNoErrors();
        Mail::fake();

        $this->post($this->url(), ['invite' => 1, 'name' => 'خالد المدعو', 'email' => 'Friend@Example.org'])->assertSessionHas('notice');
        $this->post($this->url(), ['invite' => 1, 'name' => 'خالد المدعو', 'email' => 'friend@example.org'])->assertSessionHas('error');
        $this->post($this->url(), ['invite' => 1, 'name' => 'خالد', 'email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->flushMail();

        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('friend@example.org') && $mail->invitedBy === 'سلمى التجريبية');
        Mail::assertSentCount(1);

        $this->bookKickoff(['time' => 11])->assertSessionHasNoErrors();
        $this->assertSame(['friend@example.org'], array_column(Meeting::current('TESTOFFR', 'kickoff')->guests, 'email'));
    }

    public function test_the_booked_page_offers_the_invitation_and_the_homes_show_the_meeting(): void
    {
        $this->bookKickoff();
        $owner = User::factory()->create();
        $this->project->members()->create(['user_id' => $owner->id, 'role' => 'owner', 'invited_by' => null, 'invited_name' => 'مالك تجريبي']);

        $this->get($this->url())->assertOk()->assertSee('name="invite"', false)->assertSee('دعوة شخص');
        $this->signedIn($this->manager)->get(route('projects.show', $this->project))->assertOk()->assertSee('اجتماع الانطلاق القادم')->assertSee('10:00ص');
        $this->signedIn($owner)->get(route('home'))->assertSee('اجتماع الانطلاق القادم');
        $this->signedIn($owner)->get(route('projects.show', $this->project))->assertOk()->assertSee('اجتماع الانطلاق القادم')->assertSee('/kickoff/TESTOFFR', false);
    }

    public function test_the_signatory_is_not_asked_for_a_name_or_email_the_account_already_has(): void
    {
        $signatory = User::factory()->create(['name' => 'موقّع تجريبي', 'email' => 'Signer@Example.org']);
        $this->project->members()->create(['user_id' => $signatory->id, 'role' => 'owner', 'invited_by' => null, 'invited_name' => 'موقّع']);
        Contract::create(['project_id' => $this->project->id, 'signatory_id' => $signatory->id, 'step' => 'done']);
        Mail::fake();

        $this->get($this->url(['day' => self::MONDAY, 'time' => 10]))->assertOk()->assertDontSee('يُؤكَّد الموعد باسم')->assertDontSee('name="email"', false)->assertDontSee('name="phone"', false);
        $this->post($this->url(), ['day' => self::MONDAY, 'time' => 10])->assertSessionHasNoErrors();
        $this->flushMail();

        $meeting = Meeting::current('TESTOFFR', 'kickoff');
        $this->assertSame(['موقّع تجريبي', 'signer@example.org'], [$meeting->contact_name, $meeting->contact_email]);
        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('signer@example.org') && $mail->event === 'booked');
    }
}
