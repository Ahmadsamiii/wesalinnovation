<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\Gender;
use App\Http\Middleware\SetLocale;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\SignIn;
use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Tests\TestCase;

class SessionAndPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_last_thirty_seconds_show_a_way_to_stay_or_leave(): void
    {
        $this->signedIn(User::factory()->create())->get('/')->assertOk()
            ->assertSee('data-idle="900" data-warn="30"', false)->assertSee(__('portal.session.stay'))
            ->assertSee('<form id="idle-exit" method="post" action="'.route('logout').'"', false);
    }

    public function test_fifteen_idle_minutes_end_the_session(): void
    {
        $user = User::factory()->create();
        $this->signedIn($user);
        $this->travel(14)->minutes();
        $this->get(route('home'))->assertOk();

        $this->travel(17)->minutes();

        $this->get(route('home'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(1, AuditLog::where('action', AuditAction::SessionExpired)->count());
    }

    public function test_activity_does_not_extend_past_twelve_hours(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession([
            'auth.seen_at' => now()->getTimestamp(),
            'auth.started_at' => now()->subHours(12)->subMinute()->getTimestamp(),
        ]);

        $this->post(route('session.ping'))->assertRedirect(route('login'));
    }

    public function test_every_page_sends_the_security_headers(): void
    {
        $response = $this->get(route('login'));

        $this->assertStringContainsString("default-src 'self'", $response->headers->get('Content-Security-Policy'));
        $response->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString(' style=', $response->getContent());
    }

    public function test_the_english_pages_have_no_arabic_outside_the_logo(): void
    {
        $this->withUnencryptedCookie(SetLocale::COOKIE, 'en');
        $pages = [route('login'), route('password.request'), url('/no-such-page'), route('activate', 'x')];
        $user = User::factory()->create();

        foreach ($pages as $page) {
            $this->assertEnglishOnly($this->get($page)->getContent(), $page);
        }

        $this->signedIn($user);
        $this->assertEnglishOnly($this->get(route('home'))->getContent(), 'home');
    }

    public function test_the_login_picture_follows_the_last_account_on_this_device(): void
    {
        $this->withCookie('portal_look', 'f')->get(route('login'))->assertSee('login-f.jpg');
        $this->assertSame('f', Gender::Female->look());
    }

    public function test_the_language_link_never_leaves_the_portal(): void
    {
        $this->from('https://evil.example/page')->get(route('language', 'en'))->assertRedirect(route('login'));
        $this->get(route('language', 'fr'))->assertNotFound();
    }

    public function test_the_portal_is_light_until_the_person_chooses_dark(): void
    {
        $this->get(route('login'))->assertSee('data-theme="light"', false);
        $user = User::factory()->create();
        $this->assertSame(Theme::LIGHT, $user->fresh()->theme);
        $this->signedIn($user);
        $this->get(route('home'))->assertSee('data-theme="light"', false);

        $this->from(route('home'))->get(route('theme', 'dark'))->assertRedirect(route('home'))->assertPlainCookie(Theme::COOKIE, Theme::DARK);
        $this->assertSame(Theme::DARK, $user->fresh()->theme);
        $this->withUnencryptedCookie(Theme::COOKIE, Theme::DARK)->get(route('home'))->assertSee('data-theme="dark"', false);
        $this->get(route('theme', 'light'), ['X-Requested-With' => 'XMLHttpRequest'])->assertNoContent();
        $this->assertSame(Theme::LIGHT, $user->fresh()->theme);
        $this->get(route('theme', 'blue'))->assertNotFound();
        $this->from('https://evil.example/page')->get(route('theme', 'dark'))->assertRedirect(route('login'));
    }

    public function test_signing_in_brings_the_theme_of_the_account_to_any_device(): void
    {
        foreach ([Theme::LIGHT, Theme::DARK] as $theme) {
            $user = User::factory()->create();
            $user->forceFill(['theme' => $theme])->save();
            SignIn::complete($user->fresh());
            $this->assertSame($theme, Cookie::queued(Theme::COOKIE)->getValue());
        }
    }

    private function assertEnglishOnly(string $html, string $page): void
    {
        // يُستثنى قفل الشعار وحده.
        $html = preg_replace('/<div class="lockup">.*?<\/h1>/s', '', $html);

        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $html, $page);
    }
}
