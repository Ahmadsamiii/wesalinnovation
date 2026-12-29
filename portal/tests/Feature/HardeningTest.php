<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\LinkPurpose;
use App\Enums\UserStatus;
use App\Http\Middleware\SetLocale;
use App\Mail\PasswordResetMail;
use App\Models\AccountLink;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\LoginThrottle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** حالة لكل ملاحظة من المراجعة المستقلة لكود الدخول. */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutDefer();
    }

    private function logged(AuditAction $action): int
    {
        return AuditLog::where('action', $action)->count();
    }

    private function failPassword(User $user, int $times): void
    {
        foreach (range(1, $times) as $attempt) {
            $this->passwordStep($user, 'wrong-password');
        }
    }

    public function test_an_accented_lookalike_of_an_email_is_not_accepted(): void
    {
        $lookalike = ['email' => 'víctim@wesalinnovation.sa', 'password' => 'whatever'];

        $this->post(route('login.store'), $lookalike)->assertSessionHasErrors('email');
        $this->post(route('password.email'), $lookalike)->assertSessionHasErrors('email');
        $this->assertSame(0, $this->logged(AuditAction::LoginFailed));
    }

    public function test_a_broken_user_agent_does_not_skip_the_count(): void
    {
        $user = User::factory()->create();

        $this->withHeader('User-Agent', "x\xff");
        $this->failPassword($user, 5);

        $this->assertGreaterThan(0, LoginThrottle::secondsLeft($user->email));
        $this->assertSame('x?', AuditLog::firstOrFail()->user_agent);
    }

    public function test_the_reset_link_ignores_the_host_header(): void
    {
        $user = User::factory()->create();

        $this->post('http://evil.example/forgot-password', ['email' => $user->email]);

        $this->assertStringStartsWith(config('app.url').'/reset-password/', Mail::sent(PasswordResetMail::class)->last()->url);
    }

    public function test_a_null_byte_or_an_overlong_password_is_a_plain_error(): void
    {
        $this->post(route('login.store'), ['email' => 'no.one@wesalinnovation.sa', 'password' => "ab\0cd"])
            ->assertSessionHasErrors('password');

        $token = AccountLinks::issue(User::factory()->invited()->create(), LinkPurpose::Invite, now()->addHour());
        $long = str_repeat('ب', 37);
        $this->post(route('activate.store', $token), ['password' => $long, 'password_confirmation' => $long])
            ->assertSessionHasErrors(['password' => __('portal.password.long')]);
    }

    public function test_attempts_are_reserved_before_they_are_checked(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->assertTrue(LoginThrottle::reserve('a@wesalinnovation.sa'));
        }

        $this->assertFalse(LoginThrottle::reserve('a@wesalinnovation.sa'));
        $this->assertGreaterThan(0, LoginThrottle::secondsLeft('a@wesalinnovation.sa'));
    }

    public function test_guessing_the_setup_code_locks_and_signs_out(): void
    {
        $user = User::factory()->withoutTwoFactor()->create();
        $this->signedIn($user)->withSession(['setup' => ['methods' => ['mail', 'app'], 'primary' => 'mail', 'secret' => 'A', 'step' => 1]]);
        $this->get(route('setup.mail'))->assertOk();
        $wrong = $this->boxes($this->wrongCode($this->sentCode()));

        foreach (range(1, 4) as $attempt) {
            $this->post(route('setup.mail.verify'), $wrong)->assertSessionHasErrors('code');
        }
        $this->post(route('setup.mail.verify'), $wrong)->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame(5, $this->logged(AuditAction::TwoFactorFailed));
        $this->assertSame(1, $this->logged(AuditAction::LoginLocked));
    }

    public function test_a_link_is_consumed_only_once(): void
    {
        AccountLinks::issue(User::factory()->create(), LinkPurpose::Reset, now()->addHour());
        $link = AccountLink::firstOrFail();

        $this->assertTrue(AccountLinks::consume($link));
        $this->assertFalse(AccountLinks::consume($link));
    }

    public function test_the_quiet_events_are_logged_too(): void
    {
        $user = User::factory()->create();
        $this->passwordStep($user);
        $this->passwordStep(User::factory()->create(['status' => UserStatus::Suspended]));
        $this->get(route('password.reset', 'no-such-token'));
        $this->post(route('password.email'), ['email' => 'nobody@wesalinnovation.sa']);
        $this->failPassword($user, 6);

        $this->assertSame(1, $this->logged(AuditAction::PasswordAccepted));
        $this->assertSame(2, $this->logged(AuditAction::LoginRefused));
        $this->assertSame(1, $this->logged(AuditAction::LinkRejected));
        $this->assertSame(1, $this->logged(AuditAction::PasswordResetRequested));
        $this->assertSame('127.0.0.1', AuditLog::firstOrFail()->ip_address);
    }

    public function test_english_stays_after_sign_out_and_on_error_pages(): void
    {
        $this->withUnencryptedCookie(SetLocale::COOKIE, 'en');

        $missing = $this->get('/no-such-page')->assertNotFound()->assertSee('lang="en"', false);
        $this->assertNotNull($missing->headers->get('Content-Security-Policy'));
        $this->put('/login')->assertStatus(405)->assertSee('lang="en"', false);

        $this->signedIn(User::factory()->create())->post(route('logout'));
        $this->get(route('login'))->assertSee('lang="en"', false);
    }

    public function test_the_session_id_changes_at_each_step_of_signing_in(): void
    {
        $user = User::factory()->create();
        $this->get(route('login'));
        $first = session()->getId();
        $this->passwordStep($user);
        $second = session()->getId();
        $this->get(route('two-factor'));
        $this->post(route('two-factor.verify'), $this->boxes($this->sentCode()));

        $this->assertNotSame($first, $second);
        $this->assertNotSame($second, session()->getId());
    }

    public function test_a_locked_account_cannot_finish_the_second_step(): void
    {
        $user = User::factory()->create();
        $this->passwordStep($user);
        $this->get(route('two-factor'));
        foreach (range(1, 6) as $attempt) {
            LoginThrottle::reserve($user->email);
        }

        $this->post(route('two-factor.verify'), $this->boxes($this->sentCode()))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_password_change_cancels_a_half_finished_sign_in(): void
    {
        $user = User::factory()->create();
        $this->passwordStep($user);

        $user->forceFill(['password' => 'something-else-entirely'])->save();

        $this->get(route('two-factor'))->assertRedirect(route('login'));
    }

    public function test_old_and_successful_attempts_do_not_add_up_to_a_lock(): void
    {
        $user = User::factory()->create();
        $this->failPassword($user, 4);
        $this->travel(16)->minutes();
        $this->failPassword($user, 4);
        $this->assertSame(0, LoginThrottle::secondsLeft($user->email));

        $this->passwordStep($user);
        $this->get(route('two-factor'));
        $this->post(route('two-factor.verify'), $this->boxes($this->sentCode()));
        $this->post(route('logout'));
        $this->failPassword($user, 4);

        $this->assertSame(0, LoginThrottle::secondsLeft($user->email));
    }

    public function test_suspension_and_expiry_end_the_session(): void
    {
        $user = User::factory()->create();
        $this->signedIn($user);
        $user->forceFill(['status' => UserStatus::Suspended])->save();
        $this->get(route('home'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->signedIn(User::factory()->create())->post(route('session.expire'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_forms_are_rate_limited(): void
    {
        foreach (range(1, 60) as $attempt) {
            $this->get(route('login'));
        }

        $this->get(route('login'))->assertStatus(429);
    }

    public function test_links_respect_the_account_state(): void
    {
        $active = User::factory()->create();
        $invite = AccountLinks::issue($active, LinkPurpose::Invite, now()->addHour());
        $this->get(route('activate', $invite))->assertSee(__('portal.link.title'));

        $reset = AccountLinks::issue($active, LinkPurpose::Reset, now()->addHour());
        $active->forceFill(['status' => UserStatus::Suspended])->save();
        $this->get(route('password.reset', $reset))->assertSee(__('portal.link.title'));
        $this->post(route('password.email'), ['email' => $active->email]);
        Mail::assertNothingSent();
    }

    public function test_old_audit_entries_are_pruned_after_ninety_days(): void
    {
        $this->passwordStep(User::factory()->create(), 'wrong-password');
        $this->travel(91)->days();

        $this->artisan('schedule:test', ['--name' => 'prune-audit'])->assertSuccessful();

        $this->assertSame(0, AuditLog::count());
    }

    public function test_the_server_file_repeats_the_same_headers_over_inherited_ones(): void
    {
        $htaccess = (string) file_get_contents(public_path('.htaccess'));
        $headers = $this->get(route('login'))->headers;

        foreach (['Content-Security-Policy', 'X-Content-Type-Options', 'X-Frame-Options', 'Referrer-Policy', 'Permissions-Policy'] as $name) {
            $this->assertStringContainsString('Header always set '.$name.' "'.$headers->get($name).'"', $htaccess);
        }
    }
}
