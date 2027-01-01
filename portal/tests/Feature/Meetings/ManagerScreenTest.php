<?php

namespace Tests\Feature\Meetings;

use App\Enums\PortalSystem;
use App\Http\Middleware\SetLocale;
use App\Mail\MeetingMail;
use App\Models\Meeting;
use App\Models\MeetingHours;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Meetings\Availability;
use App\Support\Meetings\CalendarFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

class ManagerScreenTest extends MeetingTestCase
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function hours(array $data): TestResponse
    {
        return $this->signedIn($this->manager)->post(route('meetings.hours'), $data + ['act' => 'save', 'day' => self::MONDAY]);
    }

    /**
     * @return array<string, list<int>>
     */
    private function open(): array
    {
        return (new Availability($this->manager))->open();
    }

    public function test_only_a_project_manager_or_the_system_admin_opens_the_screen(): void
    {
        $staff = User::factory()->create();
        $this->signedIn($staff)->get(route('meetings.index'))->assertForbidden();
        $this->signedIn($staff)->get(route('home'))->assertDontSee(route('meetings.index'));
        $this->signedIn($this->manager)->get(route('home'))->assertSee(route('meetings.index'));
        $this->signedIn($this->manager)->get(route('meetings.index'))->assertOk()->assertSee('لا اجتماعات محجوزة.')->assertSee('كل الأيام');

        $this->grant($staff, PortalSystem::Admin, 'system_admin');
        $this->signedIn($staff)->get(route('meetings.index'))->assertOk()->assertSee($this->manager->name);
        $this->signedIn($this->manager)->get(route('meetings.index', ['manager' => $staff->id]))->assertForbidden();
        $this->signedIn(User::factory()->create(['kind' => 'client']))->get(route('meetings.index'))->assertForbidden();
    }

    public function test_the_manager_closes_and_opens_times(): void
    {
        $this->hours(['hours' => [9, 10, 20]])->assertSessionHas('notice');
        $this->assertSame([9, 10, 20], $this->open()[self::MONDAY]);
        $this->assertSame(range(9, 20), $this->open()['2027-01-05']);
        $this->get($this->link(['day' => self::MONDAY]))->assertSee('>10:00ص - 11:00ص</a>', false)->assertDontSee('>11:00ص - 12:00م</a>', false);

        // أوقات كل الأيام لا تغيّر اليوم الذي له أوقات خاصة.
        $this->hours(['day' => MeetingHours::USUAL, 'hours' => [13, 14]]);
        $this->assertSame([[9, 10, 20], [13, 14]], [$this->open()[self::MONDAY], $this->open()['2027-01-05']]);
        $this->hours(['act' => 'reset']);
        $this->assertSame([13, 14], $this->open()[self::MONDAY]);
        $this->hours(['act' => 'close']);
        $this->assertArrayNotHasKey(self::MONDAY, $this->open());
        $this->hours(['act' => 'open']);
        $this->assertSame(range(9, 20), $this->open()[self::MONDAY]);
        $this->hours(['hours' => [8]])->assertSessionHasErrors();
        $this->hours(['day' => '2027-01-08'])->assertSessionHasErrors('day');
    }

    public function test_the_manager_sees_a_booking_and_cancels_it(): void
    {
        $meeting = $this->booked();
        $this->signedIn($this->manager)->get(route('meetings.index', ['day' => self::MONDAY]))->assertOk()
            ->assertSee('جهة تجريبية')->assertSee('owner@example.org')->assertSee('محجوز');
        $this->signedIn(User::factory()->create())->post(route('meetings.cancel', $meeting->id))->assertForbidden();

        Mail::fake();
        $this->signedIn($this->manager)->post(route('meetings.cancel', $meeting->id))->assertSessionHas('notice');
        $this->signedIn($this->manager)->post(route('meetings.cancel', $meeting->id));
        Mail::assertSentCount(1);
        Mail::assertSent(MeetingMail::class, fn (MeetingMail $mail): bool => $mail->hasTo('owner@example.org')
            && $mail->event === 'cancelled' && count($mail->attachments()) === 1 && str_contains(CalendarFile::of($mail->meeting, 'x'), "METHOD:CANCEL\r\n") && str_contains($mail->render(), 'اختيار موعد آخر'));
        $this->assertNull(Meeting::current('TESTOFFR'));
        $this->assertNotContains(10, $this->open()[self::MONDAY]);
        $this->book(self::MONDAY, 11)->assertSessionHasNoErrors();
        $this->assertSame(11, Meeting::current('TESTOFFR')->start()->hour);
    }

    public function test_the_manager_hears_of_a_cancellation_by_the_admin(): void
    {
        $meeting = $this->booked();
        $admin = User::factory()->create();
        $this->grant($admin, PortalSystem::Admin, 'system_admin');
        Mail::fake();
        $this->signedIn($admin)->post(route('meetings.cancel', $meeting->id))->assertRedirect();
        Mail::assertSentCount(2);
    }

    public function test_a_day_with_a_cancelled_hour_still_follows_the_usual_times(): void
    {
        $this->signedIn($this->manager)->post(route('meetings.cancel', $this->booked()->id));
        $this->hours(['day' => MeetingHours::USUAL, 'hours' => [9, 10, 11]]);
        $this->assertSame([9, 11], $this->open()[self::MONDAY]);
        $this->get(route('meetings.index', ['day' => self::MONDAY]))->assertSee('يتبع هذا اليوم')->assertSee('العودة إلى أوقات');
        $this->hours(['act' => 'reset']);
        $this->assertSame([9, 10, 11], $this->open()[self::MONDAY]);
    }

    public function test_the_admin_cancels_the_meeting_of_a_suspended_manager(): void
    {
        $meeting = $this->booked();
        $this->manager->update(['status' => 'suspended']);
        RoleAssignment::query()->delete();
        $admin = User::factory()->create();
        $this->grant($admin, PortalSystem::Admin, 'system_admin');
        $this->grant(User::factory()->create(), PortalSystem::Projects, 'project_manager');
        $page = route('meetings.index', ['manager' => $this->manager->id]);
        $this->signedIn($admin)->get($page)->assertOk()->assertSee('جهة تجريبية');
        $this->signedIn($admin)->post(route('meetings.cancel', $meeting->id))->assertRedirect(route('meetings.index'));
        $this->signedIn($admin)->get(route('meetings.index'))->assertOk();
        $this->assertNull(Meeting::current('TESTOFFR'));
    }

    public function test_a_finished_meeting_is_not_cancelled(): void
    {
        $meeting = $this->booked();
        $this->travel(2)->days();
        Mail::fake();
        $this->signedIn($this->manager)->post(route('meetings.cancel', $meeting->id));
        Mail::assertNothingSent();
        $this->assertNull($meeting->fresh()->cancelled_at);
    }

    public function test_the_english_screen_has_no_arabic_text(): void
    {
        $this->manager->update(['name' => 'Sample Manager', 'name_en' => 'Sample Manager', 'job_title_en' => 'Manager', 'locale' => 'en']);
        $this->withUnencryptedCookie(SetLocale::COOKIE, 'en');
        $this->book(changes: ['name' => 'Salma Sample']);
        $html = $this->signedIn($this->manager)->get(route('meetings.index', ['day' => self::MONDAY]))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', preg_replace('/<ul aria-labelledby="menu-language">.*?<\/ul>|<div class="nt-menu.*?<\/details>/su', '', $html));
    }

    public function test_old_meetings_and_day_times_are_deleted(): void
    {
        $this->booked();
        $this->hours(['act' => 'close']);
        $this->hours(['act' => 'close', 'day' => MeetingHours::USUAL]);
        $this->travel(95)->days();
        $this->artisan('schedule:test', ['--name' => 'prune-meetings'])->assertSuccessful();
        $this->assertSame([0, [MeetingHours::USUAL]], [Meeting::count(), MeetingHours::pluck('day')->all()]);
    }
}
