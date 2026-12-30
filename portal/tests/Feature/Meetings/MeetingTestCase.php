<?php

namespace Tests\Feature\Meetings;

use App\Enums\PortalSystem;
use App\Models\Meeting;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Meetings\MeetingOffer;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Intake\IntakeTestCase;

/** اليوم الأحد 3 يناير 2027، الساعة 8:30 صباحًا بتوقيت الرياض. */
abstract class MeetingTestCase extends IntakeTestCase
{
    protected const MONDAY = '2027-01-04';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-03 05:30:00');
        Mail::fake();
        $this->grant($this->manager, PortalSystem::Projects, 'project_manager');
    }

    protected function grant(User $user, PortalSystem $system, string $role): void
    {
        RoleAssignment::create(['user_id' => $user->id, 'system' => $system, 'role' => $role]);
    }

    /**
     * @param  array<string, string|int>  $choice
     */
    protected function link(array $choice = [], string $offer = 'TESTOFFR'): string
    {
        return MeetingOffer::url($offer).($choice === [] ? '' : '&'.http_build_query($choice));
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    protected function book(string $day = self::MONDAY, int $time = 10, array $changes = [], string $offer = 'TESTOFFR'): TestResponse
    {
        return $this->post($this->link(offer: $offer), $changes + [
            'day' => $day, 'time' => $time, 'name' => 'سلمى التجريبية', 'email' => 'owner@example.org', 'phone' => '٠٥١١ ١١١ ١١١',
        ]);
    }

    protected function booked(int $time = 10): Meeting
    {
        $this->book(self::MONDAY, $time)->assertSessionHasNoErrors();

        return Meeting::current('TESTOFFR');
    }
}
