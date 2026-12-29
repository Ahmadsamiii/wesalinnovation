<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_a_correct_password_is_only_the_first_step(): void
    {
        $user = User::factory()->create();

        $this->passwordStep($user)->assertRedirect(route('two-factor'));

        $this->assertGuest();
        $this->get(route('home'))->assertRedirect(route('login'));
    }

    /** العميل يدخل ببريده، فيُطلب بريد كامل بأحرف إنجليزية لا بريد الشركة وحده. */
    public function test_only_a_full_email_in_english_letters_is_accepted(): void
    {
        foreach (['someone', 'someone@wesalinnovation', 'sára@wesalinnovation.sa'] as $email) {
            $this->post(route('login.store'), ['email' => $email, 'password' => 'x'])
                ->assertSessionHasErrors(['email' => __('portal.login.email_invalid')]);
        }
    }

    public function test_a_wrong_password_and_an_unknown_email_look_the_same_and_are_logged(): void
    {
        $user = User::factory()->create();

        $this->passwordStep($user, 'wrong-password')->assertSessionHasErrors(['email' => __('portal.login.wrong')]);
        $this->post(route('login.store'), ['email' => 'nobody@wesalinnovation.sa', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => __('portal.login.wrong')]);

        $this->assertSame(2, AuditLog::where('action', AuditAction::LoginFailed)->count());
    }

    public function test_five_wrong_passwords_lock_the_account_for_fifteen_minutes(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            $this->passwordStep($user, 'wrong-password');
        }

        $this->passwordStep($user)->assertSessionHasErrors(['email' => trans_choice('portal.login.locked', 15)]);
        $this->assertSame(1, AuditLog::where('action', AuditAction::LoginLocked)->count());

        $this->travel(16)->minutes();
        $this->passwordStep($user)->assertRedirect(route('two-factor'));
    }

    public function test_an_unknown_email_is_locked_the_same_way(): void
    {
        $data = ['email' => 'nobody@wesalinnovation.sa', 'password' => 'wrong-password'];

        foreach (range(1, 5) as $attempt) {
            $this->post(route('login.store'), $data);
        }

        $this->post(route('login.store'), $data)
            ->assertSessionHasErrors(['email' => trans_choice('portal.login.locked', 15)]);
    }

    public function test_a_suspended_account_cannot_sign_in(): void
    {
        $user = User::factory()->create(['status' => UserStatus::Suspended]);

        $this->passwordStep($user)->assertSessionHasErrors(['email' => __('portal.login.inactive')]);
    }

    public function test_audit_entries_cannot_be_changed_or_deleted(): void
    {
        $user = User::factory()->create();
        $this->passwordStep($user, 'wrong-password');

        $this->expectException(\LogicException::class);
        AuditLog::firstOrFail()->delete();
    }
}
