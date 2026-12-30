<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_shell_offers_the_logo_for_the_dark_mode_and_the_motion_file(): void
    {
        $this->assertAppearance($this->get(route('login')));
        $this->signedIn(User::factory()->create());
        $this->assertAppearance($this->get(route('home')));
    }

    public function test_the_motion_file_respects_reduced_motion_and_print(): void
    {
        $css = (string) file_get_contents(public_path('css/motion.css'));

        $this->assertStringContainsString('@media (prefers-reduced-motion:reduce)', $css);
        $this->assertStringContainsString('@media print', $css);
        // لا يعتمد ظهور النص على برمجة: الحركة تبدأ وتنتهي بلا أصناف تضيفها الصفحة.
        $this->assertStringNotContainsString('forwards', $css);
        $this->assertStringNotContainsString(' both', $css);
    }

    private function assertAppearance(TestResponse $page): void
    {
        $page->assertOk()
            ->assertSee('<meta name="color-scheme" content="light dark">', false)
            ->assertSee('<source srcset="'.asset('images/logo-white.png').'" media="(prefers-color-scheme: dark)">', false)
            ->assertSee(asset('css/motion.css'), false);
        $this->assertFileExists(public_path('images/logo-white.png'));
    }
}
