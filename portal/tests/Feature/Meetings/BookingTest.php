<?php

namespace Tests\Feature\Meetings;

use App\Enums\PortalSystem;
use App\Http\Middleware\SetLocale;
use App\Mail\MeetingMail;
use App\Models\Holiday;
use App\Models\Meeting;
use App\Models\Notice;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Meetings\Availability;
use App\Support\Meetings\CalendarFile;
use App\Support\Meetings\MeetingOffer;
use Illuminate\Support\Facades\Mail;

class BookingTest extends MeetingTestCase
{
    public function test_the_page_opens_from_the_signed_link_only(): void
    {
        $this->get($this->link())->assertOk()->assertSee('جهة تجريبية')->assertSee('اختيار اليوم')->assertDontSee('تأكيد الموعد');
        $this->get('/meet/TESTOFFR')->assertForbidden()->assertSee('انتهت صلاحية رابط الموعد');
        $this->get(str_replace('TESTOFFR', 'OTHEROFR', $this->link()))->assertForbidden();
        $this->post('/meet/TESTOFFR', [])->assertForbidden();

        $link = $this->link();
        $this->travel(61)->days();
        $this->get($link)->assertForbidden();
    }

    public function test_days_are_working_days_and_hours_end_with_the_working_day(): void
    {
        Holiday::create(['date' => '2027-01-05', 'name' => 'إجازة']);
        $open = (new Availability($this->manager))->open();

        // اليوم 8:30: التاسعة أقرب من ساعة، فأول وقت العاشرة.
        $this->assertSame(range(10, 20), $open['2027-01-03']);
        $this->assertSame(range(9, 20), $open[self::MONDAY]);
        $this->assertArrayNotHasKey('2027-01-05', $open);
        $this->assertArrayNotHasKey('2027-01-08', $open);
        $this->assertArrayNotHasKey('2027-01-09', $open);
        $this->assertCount(20, $open);

        $page = $this->get($this->link(['day' => self::MONDAY]))->assertOk()->assertSee('>9:00ص - 10:00ص</a>', false)->assertSee('>8:00م - 9:00م</a>', false)->assertDontSee('>9:00م - 10:00م</a>', false);
        $page->assertSee('الاثنين')->assertDontSee('الجمعة')->assertDontSee('السبت');
        $this->get($this->link(['page' => 1]))->assertOk()->assertSee('الأيام السابقة')->assertDontSee('الأيام التالية');
    }

    public function test_the_chosen_time_is_shown_before_it_is_confirmed(): void
    {
        $this->get($this->link(['day' => self::MONDAY, 'time' => 10]))->assertOk()
            ->assertSee('الاثنين، 4 يناير 2027م')->assertSee('10:00ص - 11:00ص')->assertSee('ساعة واحدة')->assertSee('تأكيد الموعد');
        // وقت خارج الدوام لا يُختار من العنوان.
        $this->get($this->link(['day' => self::MONDAY, 'time' => 21]))->assertOk()->assertDontSee('الموعد المختار');
    }

    public function test_a_booking_emails_the_organisation_and_the_manager_and_leaves_a_notice(): void
    {
        $this->book()->assertRedirect();
        $meeting = Meeting::sole();
        $this->assertSame('2027-01-04 07:00:00', $meeting->starts_at->toDateTimeString());
        $this->assertSame('0511111111', $meeting->contact_phone);
        $this->assertSame($this->manager->id, $meeting->manager_id);

        Mail::assertSentCount(2);
        Mail::assertSent(MeetingMail::class, function (MeetingMail $mail): bool {
            $html = $mail->render();

            return $mail->hasTo('owner@example.org') && $mail->hasSubject('تأكيد موعد الاجتماع: جهة تجريبية')
                && str_contains($html, 'الاثنين، 4 يناير 2027م') && str_contains($html, '10:00ص - 11:00ص')
                && str_contains($html, 'ساعة واحدة') && str_contains($html, 'سلمى التجريبية') && str_contains($html, '/meet/TESTOFFR')
                && count($mail->attachments()) === 1;
        });
        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('manager.inbox@example.com')
            && $mail->forManager && str_contains($mail->render(), '0511111111'));

        $notice = Notice::sole();
        $this->assertSame([$this->manager->id, 'meeting', '/meetings?manager='.$this->manager->id], [$notice->user_id, $notice->kind, $notice->path]);
        $this->get($this->link())->assertOk()->assertSee('تم تأكيد موعد الاجتماع')->assertSee('10:00ص - 11:00ص')->assertDontSee('owner@example.org');
    }

    public function test_a_second_choice_moves_the_same_meeting(): void
    {
        $first = $this->booked();
        $this->get($this->link(['change' => 1]))->assertSee('الموعد الحالي')
            ->assertSeeInOrder(['class="mt-keep"', '<svg class="icon"', 'إبقاء الموعد الحالي'], false);
        $this->book(self::MONDAY, 18)->assertRedirect();

        $this->assertSame($first->id, Meeting::sole()->id);
        $this->assertSame(18, Meeting::sole()->start()->hour);
        $this->assertContains(10, (new Availability($this->manager))->open()[self::MONDAY]);
        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('owner@example.org') && $mail->event === 'moved');
    }

    public function test_confirming_twice_is_one_booking_and_corrects_the_details(): void
    {
        $this->booked();
        Mail::fake();
        $this->book()->assertSessionMissing('error');
        Mail::assertNothingSent();

        $this->get($this->link(['change' => 1, 'day' => self::MONDAY, 'time' => 10]))->assertOk()->assertSee('الموعد المختار');
        $this->book(changes: ['email' => 'right@example.org'])->assertSessionMissing('error');
        $this->assertSame('right@example.org', Meeting::sole()->contact_email);
        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('right@example.org') && $mail->event === 'booked');
    }

    public function test_a_move_after_the_project_changed_hands_tells_both_managers(): void
    {
        $this->booked();
        $next = User::factory()->create();
        $this->grant($next, PortalSystem::Projects, 'project_manager');
        RoleAssignment::where('user_id', $this->manager->id)->delete();
        Mail::fake();
        $this->book(self::MONDAY, 12)->assertSessionMissing('error');

        $this->assertSame($next->id, Meeting::sole()->manager_id);
        Mail::assertSentCount(3);
        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('manager.inbox@example.com')
            && $mail->event === 'cancelled' && $mail->meeting->start()->hour === 10);
    }

    public function test_no_link_works_when_no_one_can_manage_the_meeting(): void
    {
        RoleAssignment::query()->delete();
        $this->get($this->link())->assertForbidden();
    }

    public function test_unsigned_requests_do_not_use_up_the_limit_and_odd_input_is_refused(): void
    {
        foreach (range(1, 11) as $try) {
            $this->post('/meet/TESTOFFR', ['day' => 'x']);
        }

        $this->post('/meet/TESTOFFR')->assertTooManyRequests();
        $this->followingRedirects()->book(changes: ['name' => ['x'], 'phone' => ['x'], 'day' => ['x'], 'time' => ['x']])->assertOk();
        $this->get($this->link().'&day[]=y')->assertForbidden();
        $this->book()->assertSessionHasNoErrors();
        $this->assertSame(1, Meeting::count());
    }

    public function test_one_time_is_never_booked_twice(): void
    {
        $this->booked();
        $this->offer(code: 'SECONDOF');
        $this->get($this->link(['day' => self::MONDAY], 'SECONDOF'))->assertDontSee('>10:00ص - 11:00ص</a>', false);
        $this->book(offer: 'SECONDOF')->assertSessionHas('error', __('meetings.taken'));
        $this->assertSame(1, Meeting::count());

        // حجزان في اللحظة نفسها: القيد الفريد يرد الثاني.
        $row = Meeting::sole()->replicate()->fill(['holder' => 'SECONDOF']);
        $this->expectExceptionMessage('slot');
        $row->save();
    }

    public function test_a_finished_meeting_leaves_the_link_free(): void
    {
        $this->booked();
        $this->travel(2)->days();
        $this->get($this->link())->assertSee('اختيار اليوم');
        $this->book('2027-01-06', 9)->assertRedirect();
        $this->assertSame(2, Meeting::count());
    }

    public function test_wrong_details_return_to_the_same_choice(): void
    {
        $this->followingRedirects()->book(changes: ['name' => '', 'email' => 'x', 'phone' => '12'])->assertSee('الاثنين، 4 يناير 2027م')->assertSee('يلزم رقم صحيح')->assertSee('value="x"', false);
        $this->assertSame(0, Meeting::count());
        $this->book('2027-01-08')->assertSessionHas('error');
        $this->book('nonsense')->assertSessionHas('error');
    }

    public function test_the_english_page_and_mail_have_no_arabic_text(): void
    {
        $this->manager->update(['name_en' => 'Sample Manager']);
        $this->withUnencryptedCookie(SetLocale::COOKIE, 'en');
        $clean = fn (string $html): string => preg_replace('/<style>.*?<\/style>|<!--.*?-->/su', '', $html);

        foreach ([['day' => self::MONDAY, 'time' => 10], []] as $choice) {
            $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $clean($this->get($this->link($choice))->assertOk()->getContent()));
        }

        $this->book(changes: ['name' => 'Salma Sample'])->assertRedirect();
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $clean($this->get($this->link())->assertSee('10:00 AM - 11:00 AM')->getContent()));
        app()->setLocale('en');
        $mail = Mail::sent(MeetingMail::class, fn (MeetingMail $mail): bool => ! $mail->forManager)->first();
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $clean($mail->render()));

        // ما لا اسم إنجليزي له يُحذف سطره من الرسالة الإنجليزية، ويبقى في العربية.
        $mail->meeting->forceFill(['project' => 'منصة بلا ترجمة', 'project_en' => null]);
        $this->assertStringNotContainsString('منصة بلا ترجمة', $mail->render());
        $this->assertStringContainsString('منصة بلا ترجمة', $mail->locale('ar')->render());
    }

    public function test_the_calendar_file_is_valid_for_arabic_names(): void
    {
        $file = CalendarFile::of($this->booked(), str_repeat('اجتماع مع جهة، ', 12));

        $this->assertStringContainsString("DTSTART:20270104T070000Z\r\nDTEND:20270104T080000Z\r\n", $file);
        $this->assertTrue(mb_check_encoding($file, 'UTF-8'));
        $this->assertLessThanOrEqual(75, max(array_map(strlen(...), explode("\r\n", $file))));
        $this->assertStringContainsString('\\,', str_replace('،', '\\,', $file));
    }

    public function test_the_command_prints_a_working_link(): void
    {
        $this->artisan('portal:meeting-link', ['offer' => 'TESTOFFR'])->expectsOutputToContain('/meet/TESTOFFR?')->assertSuccessful();
        $this->artisan('portal:meeting-link', ['offer' => 'MISSING1'])->assertFailed();
        $this->manager->update(['status' => 'suspended']);
        $this->assertNull(MeetingOffer::find('TESTOFFR'));
    }
}
