<?php

namespace Tests;

use App\Mail\LoginCodeMail;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    /** لا يخرج من الاختبارات طلب إلى الشبكة إلا ما زُيِّف صراحة. */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected function passwordStep(User $user, string $password = UserFactory::PASSWORD): TestResponse
    {
        return $this->post(route('login.store'), ['email' => $user->email, 'password' => $password]);
    }

    /** آخر رمز أُرسل بالبريد. يلزم Mail::fake قبله. */
    protected function sentCode(): string
    {
        return Mail::sent(LoginCodeMail::class)->last()->code;
    }

    /**
     * @return array{digits: list<string>}
     */
    protected function boxes(string $code): array
    {
        return ['digits' => str_split($code)];
    }

    /** دخول قائم مع طوابع المهلة كما يضعها الدخول الحقيقي. */
    protected function signedIn(User $user): static
    {
        $now = now()->getTimestamp();

        return $this->actingAs($user)->withSession(['auth.seen_at' => $now, 'auth.started_at' => $now]);
    }

    protected function wrongCode(string $right): string
    {
        return $right === '000000' ? '111111' : '000000';
    }

    /**
     * ما يرسله نموذج التفعيل.
     *
     * @param  array<string, string>  $changes
     * @return array<string, string>
     */
    protected function activation(string $password = 'a-long-password', array $changes = []): array
    {
        return $changes + [
            'gender' => 'female', 'honorific' => 'eng',
            'password' => $password, 'password_confirmation' => $password,
        ];
    }
}
