<?php

namespace Tests\Feature\Account;

use App\Enums\PortalSystem;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class AccountTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $person;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'مدير تجريبي', 'name_en' => 'Sample Admin']);
        RoleAssignment::create(['user_id' => $this->admin->id, 'system' => PortalSystem::Admin, 'role' => 'system_admin']);
        $this->person = User::factory()->create(['name' => 'موظفة تجريبية', 'name_en' => 'Sample Person', 'job_title' => 'محللة', 'job_title_en' => 'Analyst', 'phone' => '0500000000']);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected function request(array $changes = []): array
    {
        return $changes + ['category' => 'data', 'topic' => 'phone', 'subject' => 'تحديث رقم الجوال', 'body' => 'رقم الجوال الجديد هو 0511111111 من فضلكم.'];
    }
}
