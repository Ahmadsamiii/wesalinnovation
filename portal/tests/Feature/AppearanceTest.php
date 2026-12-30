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

    public function test_a_done_message_is_a_small_toast_in_the_shell_and_errors_stay_in_the_page(): void
    {
        $this->signedIn(User::factory()->create());
        session()->flash('notice', 'تم الحفظ.');
        $page = $this->get(route('home'))->assertOk()
            ->assertSee('<div class="toast" role="status">', false)->assertSee('تم الحفظ.')->assertDontSee('alert-success');
        $this->assertStringNotContainsString('class="toast"', (string) strstr($page->getContent(), '</main>', true));

        foreach (glob(resource_path('views/components/*.blade.php')) as $view) {
            str_ends_with($view, 'toast.blade.php') || str_ends_with($view, 'layout.blade.php')
                || $this->assertStringNotContainsString("session('notice')", (string) file_get_contents($view), basename($view));
        }
    }

    public function test_no_style_or_script_follows_the_device_colour_setting(): void
    {
        foreach ([...glob(public_path('css/*.css')), ...glob(public_path('js/*.js'))] as $file) {
            $this->assertStringNotContainsString('prefers-color-scheme', (string) file_get_contents($file), basename($file));
        }
    }

    private function assertAppearance(TestResponse $page): void
    {
        $page->assertOk()
            ->assertSee('<meta name="color-scheme" content="light">', false)
            ->assertSee('<img class="on-dark" src="'.asset('images/logo-white.png').'"', false)
            ->assertSee(asset('css/motion.css'), false);
        $this->assertFileExists(public_path('images/logo-white.png'));
    }
}
