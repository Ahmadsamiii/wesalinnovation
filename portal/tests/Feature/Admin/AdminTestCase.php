<?php

namespace Tests\Feature\Admin;

use App\Enums\PortalSystem;
use App\Models\Client;
use App\Models\Project;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class AdminTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->holder(PortalSystem::Admin, 'system_admin');
    }

    protected function grant(User $user, PortalSystem $system, string $role): User
    {
        RoleAssignment::create(['user_id' => $user->id, 'system' => $system, 'role' => $role]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function holder(PortalSystem $system, string $role, array $attributes = []): User
    {
        return $this->grant(User::factory()->create($attributes), $system, $role);
    }

    protected function client(): User
    {
        return User::factory()->create(['kind' => 'client', 'email' => 'client@example.sa']);
    }

    protected function project(User $manager, string $status = 'awaiting_contract'): Project
    {
        $client = Client::firstOrCreate(['name' => 'جهة تجريبية'], ['name_en' => 'Sample organisation']);

        return Project::create([
            'client_id' => $client->id, 'manager_id' => $manager->id, 'offer_code' => 'TEST'.Project::count(),
            'name' => 'منصة تجريبية', 'name_en' => 'Sample platform', 'status' => $status,
            'manager_name' => $manager->name, 'manager_name_en' => $manager->name_en, 'manager_phone' => '0500000000',
            'total_halalas' => 30000, 'duration_days' => 10,
        ]);
    }

    /** أدوار الموظف كما ترسلها بطاقته. */
    protected function seen(User $user): string
    {
        return RoleAssignment::where('user_id', $user->id)->get()
            ->map(fn (RoleAssignment $row) => $row->system->value.'.'.$row->role)->sort()->implode(',');
    }
}
