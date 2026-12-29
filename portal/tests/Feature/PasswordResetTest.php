<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutDefer();
    }

    private function requestLink(string $email): void
    {
        $this->post(route('password.email'), ['email' => $email])
            ->assertRedirect(route('password.request'))->assertSessionHas('sent_to', $email);
    }

    private function lastLink(): string
    {
        return Mail::sent(PasswordResetMail::class)->last()->url;
    }

    public function test_the_answer_is_the_same_for_an_unknown_email(): void
    {
        $this->requestLink('nobody@wesalinnovation.sa');

        Mail::assertNothingSent();
    }

    public function test_the_link_changes_the_password_once_and_signs_out_other_sessions(): void
    {
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'other', 'user_id' => $user->id, 'payload' => '', 'last_activity' => 0]);
        $this->requestLink($user->email);
        $url = $this->lastLink();
        $data = ['password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password'];

        $this->post($url, $data)->assertOk()->assertSee(__('portal.reset.changed'));

        $this->assertTrue(Hash::check('a-brand-new-password', $user->fresh()->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertFalse($user->fresh()->needsSetup());
        $this->get($url)->assertSee(__('portal.link.title'));
    }

    public function test_the_new_password_must_differ(): void
    {
        $user = User::factory()->create();
        $this->requestLink($user->email);

        $this->post($this->lastLink(), [
            'password' => UserFactory::PASSWORD, 'password_confirmation' => UserFactory::PASSWORD,
        ])->assertSessionHasErrors(['password' => __('portal.password.same')]);
    }

    public function test_a_newer_link_cancels_the_older_one_and_links_expire(): void
    {
        $user = User::factory()->create();
        $this->requestLink($user->email);
        $old = $this->lastLink();
        $this->requestLink($user->email);
        $new = $this->lastLink();

        $this->get($old)->assertSee(__('portal.link.title'));
        $this->get($new)->assertDontSee(__('portal.link.title'));
        $this->travel(31)->minutes();
        $this->get($new)->assertSee(__('portal.link.title'));
    }

    public function test_only_three_links_are_sent_in_a_window(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            $this->requestLink($user->email);
        }

        Mail::assertSentCount(3);
    }
}
