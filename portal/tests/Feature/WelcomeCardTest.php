<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Models\User;
use App\Support\PublicImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WelcomeCardTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{Gender, string}> */
    public static function photos(): array
    {
        return ['a woman' => [Gender::Female, 'f.jpg'], 'a man' => [Gender::Male, 'm.jpg']];
    }

    #[DataProvider('photos')]
    public function test_the_card_shows_the_photo_that_matches_the_account(Gender $gender, string $file): void
    {
        // الصورة العريضة متى وُجدت، وإلا صورة الدخول.
        $file = (is_file(public_path('images/welcome-'.$file)) ? 'welcome-' : 'login-').$file;
        $card = $this->card($gender);
        [$width, $height] = getimagesize(public_path('images/'.$file));

        $this->assertStringContainsString('class="hero with-photo"', $card);
        $this->assertSame(1, substr_count($card, '<img '));
        $this->assertStringContainsString(PublicImage::url('images/'.$file).'" alt="" aria-hidden="true" width="'.$width.'" height="'.$height.'"', $card);
        $this->assertLiveClock($card);
    }

    public function test_the_card_has_no_photo_when_the_gender_is_not_recorded(): void
    {
        $card = $this->card(null);

        $this->assertStringContainsString('class="hero"', $card);
        $this->assertStringNotContainsString('<img ', $card);
        $this->assertLiveClock($card);
    }

    #[DataProvider('photos')]
    public function test_the_card_with_a_photo_carries_the_scene_without_a_button(Gender $gender, string $file): void
    {
        $page = $this->page($gender);

        $this->assertStringContainsString('js/scene-core.js" defer', $page);
        $this->assertStringContainsString('js/scene.js" defer', $page);
        $this->assertStringContainsString('<canvas data-scene="welcome-'.$gender->look().'" aria-hidden="true"></canvas>', $page);
        $this->assertStringNotContainsString('data-motion', $page);
        $this->assertDoesNotMatchRegularExpression('/<section class="hero.*?<button.*?<\/section>/s', $this->card($gender));
    }

    public function test_the_card_without_a_photo_has_no_scene(): void
    {
        $page = $this->page(null);

        $this->assertStringNotContainsString('js/scene', $page);
        $this->assertStringNotContainsString('<canvas', $page);
        $this->assertStringNotContainsString('data-motion', $page);
    }

    private function page(?Gender $gender): string
    {
        $this->signedIn(User::factory()->create(['gender' => $gender]));

        return (string) $this->get(route('home'))->assertOk()->getContent();
    }

    private function card(?Gender $gender): string
    {
        $page = $this->page($gender);
        $this->assertSame(1, preg_match('/<section class="hero.*?<\/section>/s', $page, $card));

        return $card[0];
    }

    private function assertLiveClock(string $card): void
    {
        $this->assertStringContainsString('data-day="', $card);
        $this->assertStringContainsString('data-clock="', $card);
    }
}
