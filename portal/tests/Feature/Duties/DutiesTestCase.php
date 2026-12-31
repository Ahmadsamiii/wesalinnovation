<?php

namespace Tests\Feature\Duties;

use App\Enums\PortalSystem;
use App\Models\DutyOccurrence;
use App\Models\DutyRule;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Duties\DutyFacts;
use App\Support\Duties\DutyPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** الالتزامات النظامية. اليوم 3 يناير 2027 بتوقيت الرياض، ولا بيانات حقيقية للشركة. */
abstract class DutiesTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->parse('2027-01-03 10:00', 'Asia/Riyadh'));
        Mail::fake();
        Storage::fake('local');
        $this->admin = $this->holder(PortalSystem::Admin, 'system_admin');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function holder(PortalSystem $system, string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        RoleAssignment::create(['user_id' => $user->id, 'system' => $system, 'role' => $role]);

        return $user;
    }

    protected function client(string $kind = 'client'): User
    {
        return User::factory()->create(['kind' => $kind, 'email' => $kind.'@example.sa']);
    }

    /** بيانات الشركة كما يدخلها مدير النظام، ثم تُحسب المواعيد. */
    protected function facts(array $facts): void
    {
        DutyFacts::save($facts, $this->admin);
        DutyPlanner::sync();
    }

    /** بيانات تكفي لمواعيد عدة قواعد معًا. */
    protected function companyFacts(): void
    {
        $this->facts([
            'fiscal_year_end' => '2026-12-31', 'registration_date' => '2026-03-15', 'payroll_day' => '27',
            'has_employees' => 'yes', 'pays_abroad' => 'yes', 'many_partners' => 'yes',
        ]);
    }

    protected function rule(string $code): DutyRule
    {
        return DutyRule::where('code', $code)->firstOrFail();
    }

    protected function duty(string $code): DutyOccurrence
    {
        return $this->rule($code)->occurrences()->orderBy('due_on')->firstOrFail();
    }

    /** المحاسب والموارد البشرية والشؤون القانونية وتقنية المعلومات والمدير التنفيذي. */
    protected function people(): array
    {
        return [
            'accountant' => $this->holder(PortalSystem::Finance, 'accountant'),
            'hr' => $this->holder(PortalSystem::Hr, 'hr_officer'),
            'legal' => $this->holder(PortalSystem::Legal, 'lawyer'),
            'it' => $this->holder(PortalSystem::It, 'access_officer'),
            'ceo' => $this->holder(PortalSystem::Management, 'ceo'),
        ];
    }
}
