<?php

namespace Tests\Feature\Engagements;

use App\Enums\LinkPurpose;
use App\Enums\MemberRole;
use App\Enums\PortalSystem;
use App\Enums\TwoFactorMethod;
use App\Enums\UserStatus;
use App\Mail\InvitationMail;
use App\Mail\ProjectNoticeMail;
use App\Models\Engagement;
use App\Models\Notice;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Access;
use App\Support\AccountLinks;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\Details;
use App\Support\Contracts\Tasks;
use App\Support\Projects\Members;
use App\Support\Projects\Notify;
use App\Support\Roles\RoleChanges;
use App\Support\SideNav;
use App\Support\Staff\InviteRenewal;
use App\Support\Staff\Suspension;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Contracts\ContractTestCase;

/** حساب مقدم الخدمة: يدخل برمز البريد كالعميل، ولا شيء له مما هو للموظف ولا مما هو لممثل العميل. */
class ProviderAccountTest extends ContractTestCase
{
    private User $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->provider = User::factory()->withoutTwoFactor()->create([
            'kind' => 'provider', 'email' => 'dev@provider.example', 'personal_email' => null, 'name' => 'مطوّر تجريبي', 'name_en' => 'Sample Developer',
        ]);
    }

    private function join(): void
    {
        $this->project->members()->create(['user_id' => $this->provider->id, 'role' => MemberRole::Team, 'starts_on' => '2027-01-01', 'ends_on' => '2027-06-01']);
    }

    public function test_he_signs_in_with_the_mail_code_alone_and_has_no_setup(): void
    {
        $this->passwordStep($this->provider)->assertRedirect(route('two-factor'));
        $this->get(route('two-factor'))->assertOk()->assertDontSee(route('two-factor.options'));
        $this->post(route('two-factor.method'), ['method' => 'backup'])->assertSessionHasErrors('method');
        $this->post(route('two-factor.verify'), $this->boxes($this->sentCode()))->assertRedirect(route('home'));

        $this->assertFalse($this->provider->needsSetup());
        $this->on($this->provider)->get(route('setup.methods'))->assertRedirect(route('home'));
        $this->on($this->provider)->get(route('home'))->assertOk();
    }

    public function test_activation_opens_his_home_and_his_mail_is_formal(): void
    {
        $this->provider->forceFill(['status' => UserStatus::Invited, 'password' => null, 'gender' => null])->save();
        $token = AccountLinks::issue($this->provider, LinkPurpose::Invite, now()->addHour());

        $mail = (new InvitationMail($this->provider, 'https://example.com'))->render();
        $this->assertStringContainsString('متابعة عقد الخدمات', $mail);
        $this->assertStringContainsString('سعادة', $mail);

        $this->post(route('activate.store', $token), $this->activation())->assertRedirect(route('home'));
        $this->assertSame([TwoFactorMethod::Mail, UserStatus::Active], [$this->provider->refresh()->two_factor_primary, $this->provider->status]);
        Mail::assertNothingSent();
    }

    public function test_an_expired_activation_link_is_renewed_only_while_his_contract_waits_for_him(): void
    {
        $this->provider->forceFill(['status' => UserStatus::Invited, 'password' => null])->save();
        $this->assertFalse(InviteRenewal::allows($this->provider));

        $engagement = Engagement::create([
            'project_id' => $this->project->id, 'user_id' => $this->provider->id, 'created_by' => $this->pm->id, 'step' => 'person', 'step_since' => now(),
            'name' => 'مطوّر تجريبي', 'email' => $this->provider->email, 'phone' => '0533333333', 'service' => 'تطوير برمجيات',
            'starts_on' => '2027-01-10', 'days' => 30, 'support_months' => 12, 'input' => [],
        ]);
        $this->assertTrue(InviteRenewal::allows($this->provider));

        $engagement->update(['step' => 'draft']);
        $this->assertFalse(InviteRenewal::allows($this->provider));
    }

    public function test_no_staff_role_or_system_reaches_him_even_with_a_stray_row(): void
    {
        $this->join();
        $this->assertSame('client', RoleChanges::change($this->provider, PortalSystem::Management, 'ceo', null)->reason);

        foreach ([[PortalSystem::Admin, 'system_admin'], [PortalSystem::Management, 'ceo'], [PortalSystem::Legal, 'lawyer'], [PortalSystem::Projects, 'project_manager']] as [$system, $role]) {
            RoleAssignment::create(['user_id' => $this->provider->id, 'system' => $system, 'role' => $role]);
            $this->assertFalse(Access::holds($this->provider, $system, $role));
        }

        $this->project->update(['manager_id' => $this->provider->id]);
        $this->assertSame([[], false, false], [Access::rolesFor($this->provider), Access::isAdmin($this->provider), ContractAccess::staff($this->provider)]);
        $this->assertSame([], ContractAccess::capacities($this->provider, $this->contract()));
        $this->assertSame([], SideNav::links($this->provider));

        foreach (['admin.users', 'admin.roles', 'admin.log', 'admin.invite', 'contracts.index', 'contracts.templates', 'meetings.index'] as $route) {
            $this->assertContains($this->on($this->provider)->get(route($route))->getStatusCode(), [403, 404], $route);
        }

        // العضوية وحدها هي ما يفتح له المشروع، قراءةً.
        $this->on($this->provider)->get(route('projects.show', $this->project))->assertOk();
        $this->on($this->provider)->post(route('projects.kickoff', $this->project), ['date' => '2027-01-10'])->assertForbidden();
    }

    public function test_the_admin_screens_and_commands_do_not_touch_his_account(): void
    {
        $admin = $this->admin();
        $this->on($admin)->get(route('admin.users'))->assertOk()->assertDontSee('dev@provider.example');
        $this->on($admin)->get(route('admin.user', $this->provider))->assertNotFound();
        $this->on($admin)->post(route('admin.user.suspend', $this->provider))->assertNotFound();
        $this->assertSame('client', Suspension::suspend($this->provider, null));
        $this->artisan('portal:suspend', ['email' => 'dev@provider.example'])->assertFailed();
        $this->artisan('portal:role', ['email' => 'dev@provider.example', 'system' => 'management', 'role' => 'ceo'])->assertFailed();
        $this->artisan('portal:member', ['email' => 'dev@provider.example', '--none' => true])->assertFailed();
        $this->assertTrue($this->provider->refresh()->isActive());
    }

    public function test_he_never_represents_the_client(): void
    {
        $this->join();
        $other = $this->newProject('SECONDPR');

        $this->assertTrue(Members::invite($other, 'dev@provider.example', 'اسم', $this->owner));
        $this->assertFalse(Members::own($other, 'dev@provider.example', ['name' => 'اسم'], $this->pm));
        $this->assertNull(Members::signatory($other, 'dev@provider.example', ['name' => 'اسم'], $this->pm));
        $this->assertFalse(Details::canSign('dev@provider.example'));
        $this->assertSame(0, $other->members()->where('user_id', $this->provider->id)->count());

        // وفي مشروعه لا تتحول عضويته.
        Members::invite($this->project, 'dev@provider.example', 'اسم', $this->owner);
        Members::own($this->project, 'dev@provider.example', ['name' => 'اسم'], $this->pm);
        $this->assertSame([MemberRole::Team], $this->project->members()->where('user_id', $this->provider->id)->get()->pluck('role')->all());
    }

    public function test_client_mail_notices_contract_tasks_and_tours_never_reach_him(): void
    {
        $this->join();
        $this->reach('client_review');
        Notify::owners($this->project->refresh(), 'invoice');
        Notify::now($this->project, 'gate_opened', $this->project->gates()->sole());

        Mail::assertNotSent(ProjectNoticeMail::class, fn (ProjectNoticeMail $mail): bool => $mail->hasTo('dev@provider.example'));
        $this->assertSame(0, Notice::where('user_id', $this->provider->id)->count());
        $this->assertCount(0, Tasks::for($this->provider));
        $this->assertFalse(ContractAccess::waiting($this->contract())->contains('id', $this->provider->id));

        foreach (['home' => [], 'projects.show' => $this->project] as $page => $with) {
            $html = $this->on($this->provider)->get(route($page, $with ?: ['tour' => 1]))->assertOk()->getContent();
            $this->assertStringNotContainsString('data-tour-name', $html);
            $this->assertStringNotContainsString('data-tour-replay', $html);
        }

        $this->on($this->provider)->post(route('tour'), ['name' => 'home'])->assertNotFound();
        $this->assertNull($this->provider->refresh()->tours);
    }

    public function test_his_password_reset_works_like_any_account(): void
    {
        $token = AccountLinks::issue($this->provider, LinkPurpose::Reset, now()->addHour());
        $password = 'another-long-password';
        $this->post(route('password.update', $token), ['password' => $password, 'password_confirmation' => $password])->assertOk();
        $this->passwordStep($this->provider, UserFactory::PASSWORD)->assertSessionHasErrors();
        $this->passwordStep($this->provider, $password)->assertRedirect(route('two-factor'));
    }
}
