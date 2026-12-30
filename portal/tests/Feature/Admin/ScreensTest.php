<?php

namespace Tests\Feature\Admin;

use App\Enums\AuditAction;
use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Http\Middleware\SetLocale;
use App\Mail\InvitationMail;
use App\Models\AuditLog;
use App\Models\RoleAssignment;
use App\Models\RoleBackup;
use App\Models\User;
use App\Support\Roles\RoleBackups;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;

class ScreensTest extends AdminTestCase
{
    private const SCREENS = ['admin.users', 'admin.roles', 'admin.log', 'admin.invite'];

    public function test_every_screen_opens_for_the_admin_in_both_languages(): void
    {
        $person = User::factory()->create(['last_login_at' => now()]);
        $this->artisan('portal:role', ['email' => $person->email, 'system' => 'projects', 'role' => 'project_manager']);
        $this->project($person);
        $urls = [...array_map(fn (string $name) => route($name), self::SCREENS), route('admin.user', $person), route('home')];

        foreach ($urls as $url) {
            $this->signedIn($this->admin)->get($url)->assertOk();
            $html = $this->withUnencryptedCookie(SetLocale::COOKIE, 'en')->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\p{Arabic}|admin\.[a-z]+\./u', $html, $url);
            $this->withUnencryptedCookie(SetLocale::COOKIE, 'ar');
        }
    }

    public function test_nobody_else_opens_or_uses_the_screens(): void
    {
        $person = User::factory()->create();

        foreach ([$this->holder(PortalSystem::Management, 'ceo'), $this->holder(PortalSystem::It, 'access_officer'), $this->client()] as $user) {
            foreach ([...array_map(fn (string $name) => route($name), self::SCREENS), route('admin.user', $person)] as $url) {
                $this->signedIn($user)->get($url)->assertNotFound();
            }

            $this->post(route('admin.user.roles', $person), ['seen' => '', 'roles' => ['admin' => ['system_admin']]])->assertNotFound();
            $this->post(route('admin.user.suspend', $person))->assertNotFound();
            $this->post(route('admin.user.restore', $person))->assertNotFound();
            $this->post(route('admin.roles.save'), [])->assertNotFound();
            $this->post(route('admin.invite.store'), $this->invitee())->assertNotFound();
        }

        $this->assertSame(0, RoleAssignment::where('user_id', $person->id)->count());
    }

    public function test_the_list_finds_a_person_by_name_or_email_and_treats_signs_as_text(): void
    {
        User::factory()->create(['name' => 'سلمى التجريبية', 'email' => 'salma@wesalinnovation.sa']);
        $other = User::factory()->create(['name' => 'موظف آخر']);
        $this->client();
        $this->signedIn($this->admin);

        $this->get(route('admin.users', ['q' => 'سلمى']))->assertSee('salma@wesalinnovation.sa')->assertDontSee($other->email);
        $this->get(route('admin.users', ['q' => 'SALMA@']))->assertSee('سلمى التجريبية');
        $this->get(route('admin.users', ['q' => '%']))->assertSee(__('admin.users.none'));
        $this->get(route('admin.users'))->assertDontSee('client@example.sa');
    }

    public function test_the_card_saves_the_ticked_roles(): void
    {
        $person = User::factory()->create();

        $this->signedIn($this->admin)->post(route('admin.user.roles', $person), [
            'seen' => '', 'roles' => ['projects' => ['project_manager'], 'admin' => ['system_admin'], 'hr' => ['line_manager']],
        ])->assertRedirect(route('admin.user', $person))->assertSessionHas('notice', __('admin.roles.saved'));

        $this->assertEqualsCanonicalizing(['project_manager', 'system_admin'], RoleAssignment::where('user_id', $person->id)->pluck('role')->all());
        $this->get(route('admin.user', $person))->assertSee('value="project_manager" checked', false);
    }

    public function test_a_stale_card_changes_nothing(): void
    {
        $person = $this->holder(PortalSystem::Finance, 'accountant');

        $this->signedIn($this->admin)->post(route('admin.user.roles', $person), ['seen' => '', 'roles' => ['legal' => ['lawyer']]])
            ->assertSessionHas('error', __('admin.roles.refused.stale'));

        $this->assertSame(['accountant'], RoleAssignment::where('user_id', $person->id)->pluck('role')->all());
    }

    public function test_the_only_admin_cannot_lock_everyone_out(): void
    {
        $this->signedIn($this->admin)->post(route('admin.user.roles', $this->admin), ['seen' => 'admin.system_admin'])->assertSessionHas('error');
        $this->post(route('admin.user.suspend', $this->admin))->assertSessionHas('error', __('admin.user.refused.self'));
        $this->artisan('portal:suspend', ['email' => $this->admin->email])->assertFailed();
        $this->assertTrue($this->admin->fresh()->isActive());

        $other = $this->holder(PortalSystem::Admin, 'system_admin');
        $this->post(route('admin.user.roles', $this->admin), ['seen' => 'admin.system_admin'])->assertRedirect(route('home'));
        $this->get(route('admin.users'))->assertNotFound();
        $this->artisan('portal:suspend', ['email' => $other->email])->assertFailed();
    }

    public function test_an_account_is_suspended_and_restored_from_its_card(): void
    {
        $person = User::factory()->create();
        $this->signedIn($this->admin);

        $this->post(route('admin.user.suspend', $person))->assertSessionHas('notice');
        $this->assertSame(UserStatus::Suspended, $person->fresh()->status);
        $this->post(route('admin.user.suspend', $person))->assertSessionHas('error');
        $this->get(route('admin.user', $person))->assertSee(__('admin.user.about_restore'));
        $this->post(route('admin.user.restore', $person))->assertSessionHas('notice');
        $this->assertTrue($person->fresh()->isActive());
        $this->post(route('admin.user.suspend', $client = $this->client()))->assertNotFound();
        $this->assertTrue($client->fresh()->isActive());
        $this->assertSame($this->admin->id, AuditLog::where('action', AuditAction::AccountSuspended)->firstOrFail()->meta['by']);
    }

    public function test_backups_are_saved_cleared_and_logged(): void
    {
        $person = User::factory()->create(['name' => 'بديل تجريبي']);
        $this->signedIn($this->admin);

        $this->post(route('admin.roles.save'), ['seen' => RoleBackups::fingerprint(), 'backup' => ['legal' => ['lawyer' => $person->id], 'admin' => ['system_admin' => $person->id]]])
            ->assertSessionHas('notice');
        $this->assertSame([['lawyer', $person->id]], RoleBackup::get()->map(fn ($row) => [$row->role, $row->user_id])->all());
        $this->get(route('admin.log'))->assertSee('بديل تجريبي')->assertSee(__('admin.log.action.role_backup_set'));

        $this->post(route('admin.roles.save'), ['seen' => RoleBackups::fingerprint(), 'backup' => ['legal' => ['lawyer' => $this->client()->id]]])->assertSessionHas('error');
        $this->assertSame(1, RoleBackup::count());
        $this->post(route('admin.roles.save'), ['seen' => RoleBackups::fingerprint(), 'backup' => ['legal' => ['lawyer' => null]]])->assertSessionHas('notice');
        $this->assertSame(0, RoleBackup::count());
        $this->get(route('admin.log'))->assertSee(__('admin.log.action.role_backup_set_cleared'));
    }

    public function test_the_admin_and_the_hr_officer_invite_an_employee(): void
    {
        Mail::fake();
        $officer = $this->holder(PortalSystem::Hr, 'hr_officer');

        $this->signedIn($officer)->get(route('admin.invite'))->assertOk()->assertDontSee(route('admin.users').'"', false);
        $this->post(route('admin.invite.store'), $this->invitee())->assertRedirect(route('admin.invite'))->assertSessionHas('notice');
        $person = User::where('email', 'new.person@wesalinnovation.sa')->firstOrFail();
        $this->assertSame(UserStatus::Invited, $person->status);
        $this->signedIn($this->admin)->post(route('admin.invite.store'), $this->invitee())->assertRedirect(route('admin.user', $person));
        $this->get(route('admin.invite', ['user' => $person->id]))->assertSee('new.person@example.com');

        Mail::assertSent(InvitationMail::class, 2);
        $this->assertSame([$officer->id, $this->admin->id], AuditLog::where('action', AuditAction::Invited)->get()->pluck('meta.by')->all());
    }

    public function test_an_invitation_never_takes_over_an_account(): void
    {
        Mail::fake();
        $officer = $this->holder(PortalSystem::Hr, 'hr_officer');
        $granted = $this->grant(User::factory()->invited()->create(['email' => 'new.person@wesalinnovation.sa']), PortalSystem::Admin, 'system_admin');

        $this->signedIn($officer)->post(route('admin.invite.store'), $this->invitee())->assertSessionHas('error', __('admin.invite.admin_only'));
        $this->post(route('admin.invite.store'), $this->invitee(['email' => $this->admin->email]))->assertSessionHas('error', __('admin.invite.exists'));

        Mail::assertNothingSent();
        $this->assertSame($granted->personal_email, $granted->fresh()->personal_email);
    }

    public function test_hr_cannot_redirect_the_invitation_of_a_manager_without_a_role(): void
    {
        Mail::fake();
        $officer = $this->holder(PortalSystem::Hr, 'hr_officer');
        $manager = User::factory()->invited()->create(['email' => 'new.person@wesalinnovation.sa', 'personal_email' => 'owner@example.com']);
        $this->signedIn($officer);

        $this->post(route('admin.invite.store'), $this->invitee())->assertSessionHas('error', __('admin.invite.admin_only'));
        $this->post(route('admin.invite.store'), $this->invitee(['personal_email' => 'Owner@example.com']))->assertSessionHas('notice');
        $this->project($manager);
        $this->post(route('admin.invite.store'), $this->invitee(['personal_email' => 'owner@example.com']))->assertSessionHas('error');
        $this->assertSame('owner@example.com', mb_strtolower($manager->fresh()->personal_email));

        $this->signedIn($this->admin)->post(route('admin.invite.store'), $this->invitee())->assertSessionHas('notice');
        $this->get(route('admin.log'))->assertSee(__('admin.log.personal_changed'))->assertDontSee('new.person@example.com');
        $this->get(route('admin.user', $manager))->assertSee('new.person@example.com');
    }

    public function test_the_backup_invites_while_the_hr_role_is_vacant(): void
    {
        $backup = User::factory()->create();
        RoleBackup::create(['system' => PortalSystem::Hr, 'role' => 'hr_officer', 'user_id' => $backup->id]);
        $this->signedIn($backup)->get(route('admin.invite'))->assertOk();

        $this->holder(PortalSystem::Hr, 'hr_officer');
        $this->get(route('admin.invite'))->assertNotFound();
    }

    public function test_a_stale_backups_page_changes_nothing(): void
    {
        $person = User::factory()->create();
        RoleBackup::create(['system' => PortalSystem::Legal, 'role' => 'lawyer', 'user_id' => $person->id]);

        $this->signedIn($this->admin)->post(route('admin.roles.save'), ['seen' => '', 'backup' => ['legal' => ['lawyer' => null]]])
            ->assertSessionHas('error', __('admin.backups.stale'));
        $this->assertSame(1, RoleBackup::count());
    }

    public function test_the_card_names_the_roles_that_suspension_leaves_vacant(): void
    {
        $ceo = $this->holder(PortalSystem::Management, 'ceo');
        $text = __('admin.user.vacates', ['roles' => __('portal.role.ceo.m')]);
        $this->signedIn($this->admin)->get(route('admin.user', $ceo))->assertSee($text);

        $this->holder(PortalSystem::Management, 'ceo');
        $this->get(route('admin.user', $ceo))->assertDontSee($text);
    }

    public function test_lists_in_place_of_text_do_not_break_a_page(): void
    {
        $this->signedIn($this->admin)->get('/admin/users?q[]=x')->assertOk();
        $this->from(route('admin.invite'))->post(route('admin.invite.store'), ['name' => ['x'], 'email' => ['x'], 'department_id' => ['x']])->assertSessionHasErrors();
        $this->get(route('admin.invite'))->assertOk();
    }

    public function test_bad_invitation_input_is_explained(): void
    {
        Mail::fake();
        $this->signedIn($this->admin);

        $this->post(route('admin.invite.store'), $this->invitee(['email' => 'someone@example.com', 'name_en' => 'اسم', 'gender' => ['x']]))
            ->assertSessionHasErrors(['email', 'name_en', 'gender']);
        $this->post(route('admin.invite.store'), $this->invitee(['gender' => 'female', 'honorific' => 'fadl']))->assertSessionHasErrors('honorific');
        Mail::assertNothingSent();
    }

    public function test_home_links_what_is_open_for_each_role(): void
    {
        $this->signedIn($this->admin)->get(route('home'))->assertSee(route('admin.users'))->assertSee(route('admin.invite'));
        $this->signedIn($this->holder(PortalSystem::Hr, 'hr_officer'))->get(route('home'))
            ->assertSee(route('admin.invite'))->assertDontSee(route('admin.users').'"', false);
        $this->signedIn(User::factory()->create())->get(route('home'))->assertDontSee('/admin/');
    }

    public function test_the_texts_match_in_both_languages(): void
    {
        $keys = fn (string $locale): array => array_keys(Arr::dot(require lang_path($locale.'/admin.php')));

        $this->assertSame($keys('ar'), $keys('en'));
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function invitee(array $changes = []): array
    {
        return $changes + [
            'email' => 'new.person@wesalinnovation.sa', 'personal_email' => 'new.person@example.com',
            'name' => 'موظفة تجريبية', 'name_en' => 'Sample Person', 'gender' => 'female', 'department_id' => '',
        ];
    }
}
