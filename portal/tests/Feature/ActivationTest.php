<?php

namespace Tests\Feature;

use App\Enums\TwoFactorMethod;
use App\Enums\UserStatus;
use App\Mail\InvitationMail;
use App\Models\User;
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

    public function test_the_whole_first_time_setup(): void
    {
        $url = $this->invite();
        $this->get($url)->assertOk()->assertSee('هديل')->assertSee('login-f.jpg');
        $this->post($url, ['password' => 'a-long-password', 'password_confirmation' => 'a-long-password'])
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
        $this->post($url, ['password' => 'a-long-password', 'password_confirmation' => 'a-long-password']);
        $this->post(route('logout'));
        $this->get($url)->assertOk()->assertSee(__('portal.link.title'));

        $late = $this->invite('late.person@wesalinnovation.sa');
        $this->travel(73)->hours();
        $this->get($late)->assertOk()->assertSee(__('portal.link.title'));
    }

    public function test_a_short_or_unmatched_password_is_refused(): void
    {
        $url = $this->invite();

        $this->post($url, ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors(['password' => __('portal.password.short', ['min' => 12])]);
        $this->post($url, ['password' => 'a-long-password', 'password_confirmation' => 'another-password'])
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
