<?php

namespace Tests\Feature;

use App\Http\Middleware\SetLocale;
use App\Support\PublicImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SignInSceneTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sign_in_and_error_pages_carry_the_scene_hidden_from_screen_readers(): void
    {
        foreach ([route('login'), route('password.request'), '/nothing-here'] as $url) {
            $html = (string) $this->get($url)->getContent();

            $this->assertStringContainsString('js/scene-core.js" defer', $html);
            $this->assertStringContainsString('js/scene-halo-data.js" defer', $html);
            $this->assertStringContainsString('js/scene-halo.js" defer', $html);
            $this->assertStringContainsString('js/scene.js" defer', $html);
            $this->assertMatchesRegularExpression('/<div class="picture picture-[fm]" aria-hidden="true">.*<canvas data-scene="login-[fm]"><\/canvas>\s*<\/div>/s', $html);
        }
    }

    public function test_the_screen_has_no_button_for_the_motion(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $html = (string) $this->withUnencryptedCookie(SetLocale::COOKIE, $locale)->get(route('login'))->getContent();

            $this->assertStringNotContainsString('data-motion', $html);
            $this->assertStringNotContainsString('<button class="round"', $html);
            $this->assertStringContainsString('<a class="round" href="'.route('language', $locale === 'ar' ? 'en' : 'ar').'"', $html);
        }
    }

    public function test_phones_load_the_tall_photo_alone(): void
    {
        foreach (['f', 'm'] as $look) {
            $html = (string) $this->withCookie('portal_look', $look)->get(route('login'))->getContent();
            $file = "images/login-$look-tall.jpg";
            $source = '<source media="(max-width:820px) and (orientation:portrait)" srcset="'.PublicImage::url($file).'" width="896" height="1536">';

            // الصورة الطولية متى وُجدت بمقاسها، وقبلها لا يُطلب ملف غير موجود.
            $this->assertSame(is_file(public_path($file)), str_contains($html, $source));
            $this->assertSame(is_file(public_path($file)), str_contains($html, '-tall.jpg'));
            if (is_file(public_path($file))) {
                $this->assertSame([896, 1536], array_slice((array) getimagesize(public_path($file)), 0, 2));
            }
        }
    }

    public function test_the_photo_link_changes_with_the_photo(): void
    {
        foreach (['f', 'm'] as $look) {
            $file = "images/login-$look.jpg";
            $version = substr((string) md5_file(public_path($file)), 0, 8);

            $this->withCookie('portal_look', $look)->get(route('login'))
                ->assertSee('<img src="'.asset($file).'?v='.$version.'" alt="">', false);
        }
        $this->assertSame(asset('images/none.jpg'), PublicImage::url('images/none.jpg'));
    }

    public function test_the_person_and_the_card_swap_sides_with_the_language(): void
    {
        $css = (string) file_get_contents(public_path('css/portal.css'));

        $this->assertStringContainsString('[dir=rtl] .picture{transform:scaleX(-1)}', $css);
        $this->assertMatchesRegularExpression('/\.column\{[^}]*margin-inline-end:auto/', $css);
    }

    public function test_the_scene_respects_reduced_motion_and_the_hidden_tab(): void
    {
        $js = file_get_contents(public_path('js/scene-core.js')).file_get_contents(public_path('js/scene.js'));

        $this->assertStringContainsString('(prefers-reduced-motion: reduce)', $js);
        $this->assertStringContainsString('visibilitychange', $js);
        $this->assertStringContainsString('IntersectionObserver', $js);
        // لا تُقرأ قيمة أي حقل: النبضة تعرف أن حرفًا كُتب، لا ما هو.
        $this->assertStringNotContainsString('.value', $js);
    }

    public function test_the_scene_matches_the_photos_it_is_drawn_on(): void
    {
        $scene = (string) file_get_contents(public_path('js/scene.js'));
        $halo = (string) file_get_contents(public_path('js/scene-halo-data.js'));

        foreach (['login-f', 'login-m', 'welcome-f', 'welcome-m'] as $name) {
            if (str_starts_with($name, 'welcome') && ! is_file(public_path("images/$name.jpg"))) {
                continue;
            }
            [$width, $height] = (array) getimagesize(public_path("images/$name.jpg"));
            // صورة بنسبة غير المكتوبة في scene.js لا يُرسم عليها شيء، فيُكشف هنا تغيّرها قبل ضبط مواضعها.
            $this->assertSame(1, preg_match("/'$name': \{ ratio: ([\d.]+)(?: \/ ([\d.]+))?/", $scene, $ratio));
            $this->assertEqualsWithDelta($width / $height, (float) $ratio[1] / (float) ($ratio[2] ?? 1), 0.02);
            $this->assertStringContainsString("\"$name\": {\"head\"", $halo);
        }
    }
}
