<?php

namespace Tests\Feature\Admin;

use App\Enums\AuditAction;
use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Events\RolesChanged;
use App\Models\AuditLog;
use App\Models\RoleAssignment;
use App\Models\RoleBackup;
use App\Models\User;
use App\Support\Access;
use App\Support\ProjectAccess;
use App\Support\Roles\ProjectHandover;
use App\Support\Roles\RoleChanges;
use App\Support\Roles\RoleHolders;
use App\Support\Staff\Suspension;
use Illuminate\Support\Facades\Event;

/** صلاحية مدير النظام، وأصحاب الأدوار وبدلاؤهم، وتغيير الأدوار. */
class RolesTest extends AdminTestCase
{
    public function test_only_the_system_admin_controls_everything(): void
    {
        $ceo = $this->holder(PortalSystem::Management, 'ceo');
        $project = $this->project($this->holder(PortalSystem::Projects, 'project_manager'));

        foreach (PortalSystem::cases() as $system) {
            foreach ($system->assignableRoles() as $role) {
                $this->assertTrue(Access::has($this->admin, $system, $role));
                $this->assertSame($role === 'ceo', Access::has($ceo, $system, $role));
            }
        }

        $this->assertSame('manager', ProjectAccess::role($this->admin, $project));
        $this->assertSame(1, ProjectAccess::visibleTo($this->admin)->count());
        $this->assertNull(ProjectAccess::role($ceo, $project));
        $this->assertSame(0, ProjectAccess::visibleTo($ceo)->count());
    }

    public function test_the_admin_does_not_hold_the_ceo_role_literally(): void
    {
        $this->assertFalse(Access::holds($this->admin, PortalSystem::Management, 'ceo'));
        $this->grant($this->admin, PortalSystem::Management, 'ceo');
        $this->assertTrue(Access::holds($this->admin, PortalSystem::Management, 'ceo'));
    }

    public function test_a_suspended_or_client_account_gets_no_power_from_the_grant(): void
    {
        $this->admin->forceFill(['status' => UserStatus::Suspended])->save();
        $client = $this->grant($this->client(), PortalSystem::Admin, 'system_admin');

        $this->assertFalse(Access::isAdmin($this->admin->fresh()));
        $this->assertFalse(Access::isAdmin($client));
    }

    public function test_the_backup_acts_only_while_the_role_is_vacant(): void
    {
        $backup = User::factory()->create();
        RoleBackup::create(['system' => PortalSystem::Legal, 'role' => 'lawyer', 'user_id' => $backup->id]);

        $this->assertTrue(RoleHolders::isVacant(PortalSystem::Legal, 'lawyer'));
        $this->assertSame([$backup->id], RoleHolders::acting(PortalSystem::Legal, 'lawyer')->pluck('id')->all());

        $lawyer = $this->holder(PortalSystem::Legal, 'lawyer');
        $this->assertSame([$lawyer->id], RoleHolders::acting(PortalSystem::Legal, 'lawyer')->pluck('id')->all());

        $lawyer->forceFill(['status' => UserStatus::Suspended])->save();
        $backup->forceFill(['status' => UserStatus::Suspended])->save();
        $this->assertTrue(RoleHolders::acting(PortalSystem::Legal, 'lawyer')->isEmpty());
    }

    public function test_saving_grants_and_revokes_together_and_tells_listeners_once(): void
    {
        Event::fake([RolesChanged::class]);
        $user = $this->holder(PortalSystem::Finance, 'accountant');
        $this->holder(PortalSystem::Finance, 'accountant');

        $result = RoleChanges::save($user, ['legal' => ['lawyer'], 'hr' => ['line_manager', 'payroll']], $this->admin);

        $this->assertSame([['hr', 'payroll'], ['legal', 'lawyer']], $result->granted);
        $this->assertSame([['finance', 'accountant']], $result->revoked);
        $this->assertSame($this->admin->id, AuditLog::where('action', AuditAction::RoleRevoked)->firstOrFail()->meta['by']);
        Event::assertDispatchedTimes(RolesChanged::class, 1);
    }

    public function test_the_last_holder_stays_and_nothing_else_is_saved(): void
    {
        $lawyer = $this->holder(PortalSystem::Legal, 'lawyer');

        $result = RoleChanges::save($lawyer, ['finance' => ['accountant']], $this->admin);

        $this->assertSame(['last', ['legal', 'lawyer']], [$result->reason, $result->blocked]);
        $this->assertSame(['lawyer'], RoleAssignment::where('user_id', $lawyer->id)->pluck('role')->all());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_the_command_keeps_the_last_admin_and_ceo_but_can_empty_other_roles(): void
    {
        $ceo = $this->holder(PortalSystem::Management, 'ceo');
        $lawyer = $this->holder(PortalSystem::Legal, 'lawyer');
        $revoke = fn (User $user, string $system, string $role) => $this->artisan('portal:role', [
            'email' => $user->email, 'system' => $system, 'role' => $role, '--revoke' => true,
        ]);

        $revoke($this->admin, 'admin', 'system_admin')->assertFailed();
        $revoke($ceo, 'management', 'ceo')->assertFailed();
        $revoke($lawyer, 'legal', 'lawyer')->assertSuccessful();

        $this->holder(PortalSystem::Admin, 'system_admin');
        $revoke($this->admin, 'admin', 'system_admin')->assertSuccessful();
        $this->artisan('portal:role', ['email' => $this->client()->email, 'system' => 'admin', 'role' => 'system_admin'])->assertFailed();
    }

    public function test_a_suspended_holder_does_not_count_as_another_holder(): void
    {
        $this->holder(PortalSystem::Admin, 'system_admin', ['status' => UserStatus::Suspended]);

        $this->assertTrue(RoleChanges::save($this->admin, [], $this->admin)->refused());
    }

    public function test_suspending_first_does_not_free_the_last_role(): void
    {
        $ceo = $this->holder(PortalSystem::Management, 'ceo');
        $this->assertNull(Suspension::suspend($ceo, $this->admin));

        $this->assertSame('last', RoleChanges::save($ceo->fresh(), [], $this->admin)->reason);
        $this->artisan('portal:role', ['email' => $ceo->email, 'system' => 'management', 'role' => 'ceo', '--revoke' => true])->assertFailed();

        $this->holder(PortalSystem::Management, 'ceo');
        $this->assertFalse(RoleChanges::save($ceo->fresh(), [], $this->admin)->refused());
    }

    public function test_a_role_granted_by_mistake_before_activation_can_be_revoked(): void
    {
        $invited = $this->grant(User::factory()->invited()->create(), PortalSystem::Management, 'ceo');

        $this->assertFalse(RoleChanges::save($invited, [], $this->admin)->refused());
    }

    public function test_a_new_project_goes_to_who_holds_the_role(): void
    {
        $named = User::factory()->create();
        $this->assertTrue(ProjectHandover::assignee($named)->is($named));

        $other = $this->holder(PortalSystem::Projects, 'project_manager');
        $this->assertTrue(ProjectHandover::assignee($named)->is($other));

        $this->grant($named, PortalSystem::Projects, 'project_manager');
        $this->assertTrue(ProjectHandover::assignee($named)->is($named));

        $named->forceFill(['status' => UserStatus::Suspended])->save();
        $this->assertTrue(ProjectHandover::assignee($named)->is($other));
    }

    public function test_the_migration_grants_the_role_to_managers_of_existing_projects(): void
    {
        $manager = User::factory()->create();
        $this->project($manager);
        $this->project($this->holder(PortalSystem::Projects, 'project_manager'));
        $this->project(User::factory()->create(['status' => UserStatus::Suspended]));

        (require database_path('migrations/2026_01_06_000001_grant_managers_their_role.php'))->up();

        $this->assertSame(2, RoleAssignment::where('role', 'project_manager')->count());
        $this->assertTrue(Access::holds($manager, PortalSystem::Projects, 'project_manager'));
    }

    public function test_open_projects_move_when_the_project_manager_role_is_revoked(): void
    {
        $manager = $this->holder(PortalSystem::Projects, 'project_manager');
        $open = $this->project($manager);
        $closed = $this->project($manager, 'closed');
        $other = $this->holder(PortalSystem::Projects, 'project_manager', ['name' => 'مدير آخر', 'phone' => '0555555555']);

        $result = RoleChanges::save($manager, [], $this->admin);

        $this->assertTrue($result->projectsTo->is($other));
        $open->refresh();
        $this->assertSame([$other->id, 'مدير آخر', '0555555555'], [$open->manager_id, $open->manager_name, $open->manager_phone]);
        // المغلق ينتقل الوصول إليه، ويبقى فيه اسم من أداره.
        $this->assertSame([$other->id, $manager->name], [$closed->fresh()->manager_id, $closed->fresh()->manager_name]);
        $this->assertNull(ProjectAccess::role($manager, $closed->fresh()));
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $open->manager_name_en);
        $this->assertSame($other->id, AuditLog::where('action', AuditAction::RoleRevoked)->firstOrFail()->meta['projects_to']);
        $event = $open->events()->firstOrFail();
        $this->assertSame(['manager_changed', ['from' => $manager->id, 'to' => $other->id]], [$event->type, $event->meta]);
    }

    public function test_the_backup_receives_the_projects_first_and_nobody_means_no_revoke(): void
    {
        $manager = $this->holder(PortalSystem::Projects, 'project_manager');
        $project = $this->project($manager);
        $revoke = ['email' => $manager->email, 'system' => 'projects', 'role' => 'project_manager', '--revoke' => true];

        $this->artisan('portal:role', $revoke)->assertFailed();
        $this->assertSame($manager->id, $project->fresh()->manager_id);

        $backup = User::factory()->create(['phone' => null]);
        RoleBackup::create(['system' => PortalSystem::Projects, 'role' => 'project_manager', 'user_id' => $backup->id]);
        $this->artisan('portal:role', $revoke)->assertSuccessful();

        $this->assertSame([$backup->id, '+966500039204'], [$project->fresh()->manager_id, $project->fresh()->manager_phone]);
    }
}
