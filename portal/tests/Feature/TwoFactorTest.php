<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\TwoFactorMethod;
use App\Mail\LoginCodeMail;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\BackupCodes;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_the_emailed_code_completes_the_sign_in_without_a_remember_cookie(): void
    {
        $user = User::factory()->create();
        $this->passwordStep($user);
        $this->get(route('two-factor'))->assertOk()->assertSee($user->maskedInbox());
        Mail::assertSent(LoginCodeMail::class, fn (LoginCodeMail $mail) => $mail->hasTo($user->personal_email));

        $response = $this->post(route('two-factor.verify'), $this->boxes($this->sentCode()));

        $response->assertRedirect(route('home'))->assertCookie('portal_look', 'm');
        $this->assertAuthenticatedAs($user);
        $names = array_map(fn ($cookie) => $cookie->getName(), $response->headers->getCookies());
        $this->assertEmpty(array_filter($names, fn (string $name) => str_starts_with($name, 'remember_')));
    }

    public function test_the_step_cannot_be_reached_without_the_password_or_after_ten_minutes(): void
    {
        $this->get(route('two-factor'))->assertRedirect(route('login'));

        $this->passwordStep(User::factory()->create());
        $this->travel(11)->minutes();

        $this->get(route('two-factor'))->assertRedirect(route('login'));
    }

    public function test_an_emailed_code_expires(): void
    {
        config(['portal.pending_login_minutes' => 30]);
        $this->passwordStep(User::factory()->create());
        $this->get(route('two-factor'));
        $code = $this->sentCode();
        $this->travel(11)->minutes();

        $this->post(route('two-factor.verify'), $this->boxes($code))->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_arabic_digits_are_accepted(): void
    {
        $user = User::factory()->create();
        $this->passwordStep($user);
        $this->get(route('two-factor'));
        $arabic = strtr($this->sentCode(), ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤',
            '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);

        $this->post(route('two-factor.verify'), ['code' => $arabic])->assertRedirect(route('home'));
    }

    public function test_the_app_code_works_once(): void
    {
        $user = User::factory()->create(['two_factor_primary' => TwoFactorMethod::App]);
        $code = Totp::codeAt($user->two_factor_secret, intdiv(now()->getTimestamp(), 30));

        $this->passwordStep($user);
        $this->post(route('two-factor.verify'), $this->boxes($code))->assertRedirect(route('home'));
        Mail::assertNothingSent();

        $this->post(route('logout'));
        $this->passwordStep($user);
        $this->post(route('two-factor.verify'), $this->boxes($code))->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_backup_code_works_once(): void
    {
        $user = User::factory()->create();
        $codes = BackupCodes::generate($user);
        $this->passwordStep($user);
        $this->post(route('two-factor.method'), ['method' => 'backup']);

        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertRedirect(route('home'));
        $this->assertSame(1, AuditLog::where('action', AuditAction::BackupCodeUsed)->count());

        $this->post(route('logout'));
        $this->passwordStep($user);
        $this->post(route('two-factor.method'), ['method' => 'backup']);
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');
    }

    public function test_wrong_codes_lock_the_account_even_across_new_password_steps(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            $this->passwordStep($user);
            $this->get(route('two-factor'));
            $this->post(route('two-factor.verify'), $this->boxes($this->wrongCode($this->sentCode())));
        }

        $this->assertGuest();
        $this->passwordStep($user)->assertSessionHasErrors(['email' => trans_choice('portal.login.locked', 15)]);
        $this->assertSame(5, AuditLog::where('action', AuditAction::TwoFactorFailed)->count());
    }

    public function test_resending_waits_a_minute(): void
    {
        $this->passwordStep(User::factory()->create());
        $this->get(route('two-factor'));

        $this->post(route('two-factor.resend'));
        Mail::assertSentCount(1);

        $this->travel(61)->seconds();
        $this->post(route('two-factor.resend'));
        Mail::assertSentCount(2);
    }

    public function test_an_account_without_two_factor_can_only_use_the_company_mail(): void
    {
        $user = User::factory()->withoutTwoFactor()->create();
        $this->passwordStep($user);

        $this->post(route('two-factor.method'), ['method' => 'app'])->assertSessionHasErrors('method');
        $this->get(route('two-factor'));
        $this->post(route('two-factor.verify'), $this->boxes($this->sentCode()))
            ->assertRedirect(route('setup.methods'));
        $this->get(route('home'))->assertRedirect(route('setup.methods'));
    }

    public function test_the_secret_is_encrypted_in_the_database(): void
    {
        $user = User::factory()->create();

        $stored = \DB::table('users')->where('id', $user->id)->value('two_factor_secret');

        $this->assertNotSame($user->two_factor_secret, $stored);
        $this->assertStringNotContainsString($user->two_factor_secret, $stored);
    }
}
