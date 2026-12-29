<?php

namespace Tests\Feature;

use App\Mail\LoginCodeMail;
use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** ما ترسله البوابة يذهب إلى البريد الشخصي، وبريد الشركة للدخول وحده. */
class PersonalInboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_the_sign_in_code_goes_to_the_personal_email_and_is_shown_masked(): void
    {
        $user = User::factory()->create(['personal_email' => 'someone.private@example.com']);
        $this->passwordStep($user);

        $this->get(route('two-factor'))->assertOk()
            ->assertSee('so•••@example.com')->assertDontSee('someone.private@example.com');

        Mail::assertSent(LoginCodeMail::class, fn (LoginCodeMail $mail) => $mail->hasTo('someone.private@example.com')
            && ! $mail->hasTo($user->email));
    }

    public function test_the_reset_link_goes_to_the_personal_email(): void
    {
        $user = User::factory()->create(['personal_email' => 'someone.private@example.com']);

        $this->post(route('password.email'), ['email' => $user->email]);

        Mail::assertSent(PasswordResetMail::class, fn (PasswordResetMail $mail) => $mail->hasTo('someone.private@example.com')
            && ! $mail->hasTo($user->email));
    }

    public function test_an_account_without_a_personal_email_is_reached_on_its_sign_in_address(): void
    {
        $user = User::factory()->create(['personal_email' => null]);

        $this->assertSame($user->email, $user->inbox());
        $this->assertSame($user->email, $user->maskedInbox());
    }
}
