<?php

namespace Tests\Feature;

use App\Enums\PortalSystem;
use App\Enums\TwoFactorMethod;
use App\Enums\UserStatus;
use App\Mail\InvitationMail;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Theme;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ActivationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function invite(string $email = 'new.person@wesalinnovation.sa'): string
    {
        $this->artisan('portal:invite', [
            'email' => $email, '--personal' => 'new.person@example.com',
            '--name' => 'هديل', '--name-en' => 'Hadeel', '--gender' => 'female',
        ])->assertSuccessful();

        return Mail::sent(InvitationMail::class)->last()->url;
    }

    public function test_the_invitation_goes_to_the_personal_email_and_carries_no_password(): void
    {
        $this->invite();

        Mail::assertSent(InvitationMail::class, function (InvitationMail $mail) {
            return $mail->hasTo('new.person@example.com')
                && str_contains($mail->render(), 'new.person@wesalinnovation.sa');
        });
        $this->assertSame(UserStatus::Invited, User::firstOrFail()->status);
    }

    public function test_the_command_refuses_a_non_company_email_and_an_active_account(): void
    {
        $this->artisan('portal:invite', ['email' => 'a@example.com'])->assertFailed();

        $user = User::factory()->create();
        $this->artisan('portal:invite', [
            'email' => $user->email, '--personal' => 'x@example.com', '--name' => 'x', '--gender' => 'male',
        ])->assertFailed();

        Mail::assertNothingSent();
    }

    public function test_the_new_account_chooses_its_theme_and_light_is_the_default(): void
    {
        $url = $this->invite();
        $page = $this->get($url)->assertOk()->assertSee(__('portal.setup.language'));
        $page->assertSee('اللغة المفضلة لعرض المنصة');
        $this->assertMatchesRegularExpression('/value="light"[^>]*checked/', $page->getContent());
        $this->assertDoesNotMatchRegularExpression('/value="dark"[^>]*checked/', $page->getContent());

        $this->post($url, ['theme' => 'blue'] + $this->activation())->assertSessionHasErrors('theme');
        $this->post($url, ['theme' => Theme::DARK] + $this->activation())->assertPlainCookie(Theme::COOKIE, Theme::DARK);
        $this->assertSame(Theme::DARK, User::firstOrFail()->theme);
    }

    public function test_the_whole_first_time_setup(): void
    {
        $url = $this->invite();
        $this->get($url)->assertOk()->assertSee('هديل')->assertSee('login-f.jpg');
        $this->post($url, $this->activation())
            ->assertRedirect(route('setup.methods'));

        $this->post(route('setup.methods.store'), ['methods' => ['mail', 'app'], 'primary' => 'app'])
            ->assertRedirect(route('setup.app'));
        $this->get(route('setup.app'))->assertOk()->assertSee('<svg', false);
        $secret = session('setup.secret');
        $code = Totp::codeAt($secret, intdiv(now()->getTimestamp(), 30));
        $this->post(route('setup.app.verify'), $this->boxes($code))->assertRedirect(route('setup.mail'));

        $this->get(route('setup.mail'))->assertOk();
        $this->post(route('setup.mail.verify'), $this->boxes($this->sentCode()))->assertRedirect(route('setup.codes'));
        $this->get(route('setup.codes'))->assertOk();
        $this->assertCount(10, session('setup.codes'));
        $this->post(route('setup.codes.confirm'), [])->assertSessionHasErrors('saved');
        $this->post(route('setup.codes.confirm'), ['saved' => '1'])->assertRedirect(route('setup.done'));

        $user = User::firstOrFail();
        $this->assertSame(TwoFactorMethod::App, $user->two_factor_primary);
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertFalse($user->needsSetup());
        $this->assertSame(10, $user->backupCodes()->count());
        $this->get(route('home'))->assertOk();
    }

    public function test_setup_steps_cannot_be_skipped(): void
    {
        $user = User::factory()->withoutTwoFactor()->create();

        $this->signedIn($user)->get(route('setup.mail'))->assertRedirect(route('setup.methods'));
        $this->post(route('setup.codes.confirm'), ['saved' => '1'])->assertRedirect(route('setup.methods'));
        $this->assertTrue($user->fresh()->needsSetup());
    }

    public function test_an_account_that_finished_setup_cannot_replace_its_methods_from_here(): void
    {
        $user = User::factory()->create();

        $this->signedIn($user)->post(route('setup.methods.store'), ['primary' => 'mail'])
            ->assertRedirect(route('home'));
    }

    public function test_the_link_works_once_and_expires(): void
    {
        $url = $this->invite();
        $this->post($url, $this->activation());
        $this->post(route('logout'));
        $this->get($url)->assertOk()->assertSee(__('portal.link.title'));

        $late = $this->invite('late.person@wesalinnovation.sa');
        $this->travel(73)->hours();
        $this->get($late)->assertOk()->assertSee(__('portal.link.title'));
    }

    /** المدعو الذي له دور ينتظره عمله، فيطلب رابطًا جديدًا بنفسه. والجواب على الشاشة لا يكشف من له حساب. */
    public function test_an_invited_employee_with_a_role_asks_for_a_new_link(): void
    {
        $old = $this->invite();
        $user = User::firstOrFail();
        RoleAssignment::create(['user_id' => $user->id, 'system' => PortalSystem::Management, 'role' => 'ceo']);
        $this->travel(config('portal.invite_hours') + 1)->hours();
        $this->get($old)->assertSee(__('portal.link.client_email'))->assertSee(__('portal.link.invite'));
        Mail::fake();

        $this->renew($user->email);
        $new = Mail::sent(InvitationMail::class)->sole();
        $this->assertTrue($new->hasTo('new.person@example.com'));
        $this->assertNotSame($old, $new->url);
        $this->get($new->url)->assertOk()->assertSee('هديل');
    }

    public function test_nobody_else_gets_a_link_and_the_answer_is_the_same(): void
    {
        $this->invite();
        $active = User::factory()->create();
        RoleAssignment::create(['user_id' => $active->id, 'system' => PortalSystem::Management, 'role' => 'ceo']);
        Mail::fake();

        // مدعو بلا دور، ثم حساب مفعّل، ثم بريد لا حساب له.
        foreach (['new.person@wesalinnovation.sa', $active->email, 'nobody@wesalinnovation.sa'] as $email) {
            $this->renew($email);
        }

        Mail::assertNothingSent();
    }

    /** البريد الشخصي قد يكون مكتوبًا خطأ، فلا يُجدد رابط مدير النظام ولا دعوة مضى عليها أسبوع. */
    public function test_an_old_invitation_and_the_admins_are_renewed_by_whoever_added_them(): void
    {
        $this->invite();
        $role = RoleAssignment::create(['user_id' => User::firstOrFail()->id, 'system' => PortalSystem::Admin, 'role' => 'system_admin']);
        $this->travel(config('portal.invite_hours') + 1)->hours();
        Mail::fake();
        $this->renew('new.person@wesalinnovation.sa');

        $role->update(['system' => PortalSystem::Management, 'role' => 'ceo']);
        $this->travel(8)->days();
        $this->renew('new.person@wesalinnovation.sa');

        Mail::assertNothingSent();
    }

    /** طلب صاحبها رابطًا بعد آخر لا يمدد المدة: تُحسب من آخر دعوة أرسلها أحد. */
    public function test_asking_again_and_again_does_not_extend_the_week(): void
    {
        $this->invite();
        RoleAssignment::create(['user_id' => User::firstOrFail()->id, 'system' => PortalSystem::Management, 'role' => 'ceo']);
        Mail::fake();

        foreach ([5, 4, 4] as $days) {
            $this->travel($days)->days();
            $this->renew('new.person@wesalinnovation.sa');
        }

        Mail::assertSentCount(2);
    }

    private function renew(string $email): void
    {
        $this->post(route('activate.resend'), ['email' => $email])->assertRedirect(route('login'))->assertSessionHas('notice', __('portal.link.sent'));
        $this->get(route('login'));
    }

    public function test_a_short_or_unmatched_password_is_refused(): void
    {
        $url = $this->invite();

        $this->post($url, $this->activation('short'))
            ->assertSessionHasErrors(['password' => __('portal.password.short', ['min' => 12])]);
        $this->post($url, $this->activation(changes: ['password_confirmation' => 'another-password']))
            ->assertSessionHasErrors(['password' => __('portal.password.mismatch')]);
    }

    public function test_it_can_reset_two_factor_for_a_lost_phone(): void
    {
        $user = User::factory()->create();

        $this->artisan('portal:reset-two-factor', ['email' => $user->email])->assertSuccessful();

        $this->assertTrue($user->fresh()->needsSetup());
        $this->assertNull($user->fresh()->two_factor_secret);
    }
}
