<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** يختار صاحب الحساب البريد أو التطبيق أو كليهما، ولا يُطلب منه غير ما اختار. */
class VerificationChoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_email_alone_skips_the_app_step(): void
    {
        $user = User::factory()->withoutTwoFactor()->create();

        $this->signedIn($user)->post(route('setup.methods.store'), ['methods' => ['mail'], 'primary' => 'app'])
            ->assertRedirect(route('setup.mail'));
        $this->get(route('setup.app'))->assertRedirect(route('setup.methods'));
        $this->get(route('setup.mail'))->assertOk();
        $this->post(route('setup.mail.verify'), $this->boxes($this->sentCode()))->assertRedirect(route('setup.codes'));
        $this->post(route('setup.codes.confirm'), ['saved' => '1'])->assertRedirect(route('setup.done'));

        $fresh = $user->fresh();
        $this->assertSame(['mail', null, true], [$fresh->two_factor_primary->value, $fresh->two_factor_secret, $fresh->two_factor_mail]);
    }

    public function test_the_app_alone_skips_the_email_step_and_offers_no_email_code_later(): void
    {
        $user = User::factory()->withoutTwoFactor()->create();

        $this->signedIn($user)->post(route('setup.methods.store'), ['methods' => ['app']])->assertRedirect(route('setup.app'));
        $this->get(route('setup.mail'))->assertRedirect(route('setup.methods'));
        $this->get(route('setup.app'))->assertOk();
        $code = Totp::codeAt(session('setup.secret'), intdiv(now()->getTimestamp(), 30));
        $this->post(route('setup.app.verify'), $this->boxes($code))->assertRedirect(route('setup.codes'));
        $this->post(route('setup.codes.confirm'), ['saved' => '1'])->assertRedirect(route('setup.done'));
        $this->assertFalse($user->fresh()->two_factor_mail);

        $this->post(route('logout'));
        $this->passwordStep($user->fresh());
        $this->post(route('two-factor.method'), ['method' => 'mail'])->assertSessionHasErrors('method');
        $this->get(route('two-factor'))->assertOk()->assertSee(__('portal.two_factor.from_app'));
        Mail::assertNothingSent();
    }

    public function test_a_setup_session_from_before_the_choice_starts_again(): void
    {
        $user = User::factory()->withoutTwoFactor()->create();
        $old = ['setup' => ['primary' => 'mail', 'secret' => 'A', 'step' => 1, 'codes' => ['12345678']]];

        $this->signedIn($user)->withSession($old)->get(route('setup.codes'))->assertRedirect(route('setup.methods'));
        $this->withSession($old)->post(route('setup.codes.confirm'), ['saved' => '1'])->assertRedirect(route('setup.methods'));
        $this->assertTrue($user->fresh()->needsSetup());
    }

    public function test_at_least_one_method_is_required_and_two_need_a_main_one(): void
    {
        $user = User::factory()->withoutTwoFactor()->create();

        $this->signedIn($user)->post(route('setup.methods.store'), [])->assertSessionHasErrors('methods');
        $this->post(route('setup.methods.store'), ['methods' => ['backup']])->assertSessionHasErrors('methods.0');
        $this->post(route('setup.methods.store'), ['methods' => ['mail', 'app']])->assertSessionHasErrors('primary');
    }

    public function test_a_suspended_account_cannot_sign_in_or_reset_and_can_be_restored(): void
    {
        $user = User::factory()->create();

        $this->artisan('portal:suspend', ['email' => $user->email])->assertSuccessful();
        $this->post(route('password.email'), ['email' => $user->email]);
        $this->passwordStep($user->fresh());
        $this->get(route('two-factor'))->assertRedirect(route('login'));
        Mail::assertNothingSent();

        $this->artisan('portal:suspend', ['email' => $user->email, '--restore' => true])->assertSuccessful();
        $this->assertTrue($user->fresh()->isActive());
    }
}
