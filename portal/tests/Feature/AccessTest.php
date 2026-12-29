<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\Gender;
use App\Enums\PortalSystem;
use App\Http\Middleware\SetLocale;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_employee_gets_the_shared_systems_only(): void
    {
        $this->assertSame([
            'attendance' => ['employee'],
            'it' => ['requester'],
            'training' => ['trainee'],
            'hr' => ['employee'],
            'legal' => ['requester'],
        ], Access::rolesFor(User::factory()->create()));
    }

    public function test_a_grant_touches_one_account_and_one_role_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $shared = Access::rolesFor($other);
        $this->artisan('portal:role', ['email' => $user->email, 'system' => 'finance', 'role' => 'accountant']);
        $this->artisan('portal:role', ['email' => $user->email, 'system' => 'projects', 'role' => 'member']);
        $this->artisan('portal:department', ['code' => 'ops', '--name' => 'العمليات', '--name-en' => 'Operations', '--manager' => $user->email]);

        $this->assertSame($shared, Access::rolesFor($other));

        $this->artisan('portal:role', ['email' => $user->email, 'system' => 'finance', 'role' => 'accountant', '--revoke' => true]);
        $this->assertTrue(Access::has($user, PortalSystem::Projects, 'member'));
    }

    public function test_only_real_changes_are_logged(): void
    {
        $user = User::factory()->create();
        $grant = ['email' => $user->email, 'system' => 'finance', 'role' => 'accountant'];

        $this->artisan('portal:role', $grant + ['--revoke' => true])->assertSuccessful();
        $this->artisan('portal:role', $grant)->assertSuccessful();
        $this->artisan('portal:role', $grant)->assertSuccessful();

        $this->assertSame(1, AuditLog::where('action', AuditAction::RoleGranted)->count());
        $this->assertSame(0, AuditLog::where('action', AuditAction::RoleRevoked)->count());
    }

    public function test_a_manager_can_be_relieved_and_the_change_is_logged(): void
    {
        $user = User::factory()->create();
        $department = ['code' => 'ops', '--name' => 'العمليات', '--name-en' => 'Operations'];
        $this->artisan('portal:department', $department + ['--manager' => $user->email]);

        $this->artisan('portal:department', ['code' => 'ops', '--manager' => ''])->assertSuccessful();

        $this->assertSame(['employee'], Access::rolesFor($user)['hr']);
        $entry = AuditLog::where('action', AuditAction::DepartmentSaved)->latest('id')->firstOrFail();
        $this->assertSame($user->id, $entry->meta['before']['manager_id']);
        $this->assertNull($entry->meta['after']['manager_id']);
    }

    public function test_bad_department_input_is_refused(): void
    {
        $this->artisan('portal:department', ['code' => 'Sales Team', '--name' => 'x', '--name-en' => 'x'])->assertFailed();
        $this->artisan('portal:department', ['code' => 'ops'])->assertFailed();
        $this->artisan('portal:department', ['code' => 'ops', '--name' => str_repeat('x', 101), '--name-en' => 'x'])->assertFailed();
        $this->artisan('portal:department', ['code' => 'ops', '--name' => 'x', '--name-en' => 'x', '--manager' => 'no@wesalinnovation.sa'])->assertFailed();

        $this->assertSame(0, Department::count());
    }

    public function test_members_move_between_departments(): void
    {
        $user = User::factory()->create();
        $this->artisan('portal:department', ['code' => 'ops', '--name' => 'العمليات', '--name-en' => 'Operations']);

        $this->artisan('portal:member', ['email' => $user->email, 'code' => 'ops'])->assertSuccessful();
        $this->assertSame(Department::firstOrFail()->id, $user->fresh()->department_id);
        $this->artisan('portal:member', ['email' => $user->email])->assertFailed();
        $this->artisan('portal:member', ['email' => $user->email, '--none' => true])->assertSuccessful();

        $this->assertNull($user->fresh()->department_id);
        $this->assertSame(2, AuditLog::where('action', AuditAction::MemberMoved)->count());
    }

    public function test_an_invitation_places_the_account_in_its_department(): void
    {
        Mail::fake();
        $this->artisan('portal:department', ['code' => 'first', '--name' => 'أ', '--name-en' => 'A']);
        $this->artisan('portal:department', ['code' => 'ops', '--name' => 'العمليات', '--name-en' => 'Operations']);
        $invite = ['email' => 'new@wesalinnovation.sa', '--personal' => 'new@example.com', '--name' => 'ن', '--gender' => 'male'];

        $this->artisan('portal:invite', $invite + ['--department' => 'none'])->assertFailed();
        $this->artisan('portal:invite', $invite + ['--department' => 'ops'])->assertSuccessful();

        $this->assertSame(Department::where('code', 'ops')->value('id'), User::firstOrFail()->department_id);
    }

    public function test_no_role_belongs_to_two_systems(): void
    {
        $roles = array_merge(...array_map(fn (PortalSystem $system) => $system->assignableRoles(), PortalSystem::cases()));

        $this->assertSame($roles, array_unique($roles));
    }

    public function test_a_role_opens_its_system_and_can_be_taken_back(): void
    {
        $user = User::factory()->create();

        $this->artisan('portal:role', ['email' => $user->email, 'system' => 'finance', 'role' => 'accountant'])->assertSuccessful();
        $this->assertTrue(Access::has($user, PortalSystem::Finance, 'accountant'));
        $this->assertFalse(Access::has($user, PortalSystem::Business, 'accountant'));

        $this->artisan('portal:role', ['email' => $user->email, 'system' => 'finance', 'role' => 'accountant', '--revoke' => true])->assertSuccessful();
        $this->assertArrayNotHasKey('finance', Access::rolesFor($user));
        $this->assertSame(1, AuditLog::where('action', AuditAction::RoleGranted)->count());
        $this->assertSame(1, AuditLog::where('action', AuditAction::RoleRevoked)->count());
    }

    public function test_a_role_belongs_to_one_system_and_line_manager_cannot_be_granted(): void
    {
        $user = User::factory()->create();

        $this->artisan('portal:role', ['email' => $user->email, 'system' => 'hr', 'role' => 'accountant'])->assertFailed();
        $this->artisan('portal:role', ['email' => $user->email, 'system' => 'hr', 'role' => 'line_manager'])->assertFailed();
    }

    public function test_heading_a_department_makes_a_line_manager(): void
    {
        $user = User::factory()->create();

        $this->artisan('portal:department', [
            'code' => 'legal', '--name' => 'الشؤون القانونية', '--name-en' => 'Legal Affairs', '--manager' => $user->email,
        ])->assertSuccessful();

        $this->assertSame(['line_manager', 'employee'], Access::rolesFor($user)['hr']);
        $this->assertSame(['line_manager', 'employee'], Access::rolesFor($user)['attendance']);
        $this->assertSame($user->id, Department::firstOrFail()->manager_id);
    }

    public function test_the_gateway_shows_the_roles_in_the_account_gender_and_language(): void
    {
        $user = User::factory()->create(['gender' => Gender::Female]);
        $this->artisan('portal:role', ['email' => $user->email, 'system' => 'finance', 'role' => 'accountant']);

        $this->signedIn($user)->get(route('home'))->assertOk()
            ->assertSee('محاسبة')->assertSee('مقدّمة طلب')->assertDontSee('نظام إدارة المشاريع');
    }

    public function test_the_gateway_uses_the_male_form_and_english(): void
    {
        $user = User::factory()->create(['gender' => Gender::Male]);
        $this->artisan('portal:role', ['email' => $user->email, 'system' => 'finance', 'role' => 'accountant']);
        $this->signedIn($user)->get(route('home'))->assertSee('محاسب')->assertDontSee('محاسبة')->assertDontSee('مقدّمة');

        $html = $this->withUnencryptedCookie(SetLocale::COOKIE, 'en')->get(route('home'))
            ->assertSee('Accountant')->assertSee('Financial Resources Management')->getContent();
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $html);
    }

    public function test_every_system_and_role_has_text_in_both_languages(): void
    {
        $keys = [];

        foreach (PortalSystem::cases() as $system) {
            array_push($keys, 'portal.system.'.$system->value.'.name', 'portal.system.'.$system->value.'.about');
            $roles = array_filter([...$system->assignableRoles(), $system->baseRole()]);

            foreach ($system->hasLineManagers() ? [...$roles, 'line_manager'] : $roles as $role) {
                array_push($keys, 'portal.role.'.$role.'.m', 'portal.role.'.$role.'.f');
            }
        }

        foreach (array_keys(__('portal.role_about', [], 'ar')) as $role) {
            $keys[] = 'portal.role_about.'.$role;
        }

        foreach (['ar', 'en'] as $locale) {
            foreach ($keys as $key) {
                // بلا رجوع إلى الإنجليزية: النص الناقص بالعربية يُكشف.
                $this->assertTrue(Lang::has($key, $locale, false), $locale.' '.$key);
            }
        }
    }
}
