<?php

namespace Tests\Feature\Account;

use App\Http\Middleware\SetLocale;
use App\Models\User;

class AccountTest extends AccountTestCase
{
    public function test_the_page_is_for_a_signed_in_person_only(): void
    {
        $this->get(route('account'))->assertRedirect(route('login'));
    }

    public function test_it_shows_the_persons_own_details_and_nobody_elses(): void
    {
        $other = User::factory()->create(['name' => 'شخص آخر', 'email' => 'other@wesalinnovation.sa']);

        $this->signedIn($this->person)->get(route('account'))->assertOk()
            ->assertSee('موظفة تجريبية')->assertSee('محللة')->assertSee($this->person->email)->assertSee('0500000000')
            ->assertSee(route('support.create', ['category' => 'data']), false)
            ->assertDontSee('other@wesalinnovation.sa')->assertDontSee($other->name);
    }

    public function test_the_personal_email_is_shown_masked(): void
    {
        $this->signedIn($this->person)->get(route('account'))->assertOk()
            ->assertSee($this->person->maskedInbox())->assertDontSee($this->person->personal_email);
    }

    public function test_the_page_and_the_menu_open_in_both_languages_without_stray_text(): void
    {
        foreach ([route('account'), route('support.index'), route('support.create')] as $url) {
            $this->signedIn($this->person)->get($url)->assertOk();
            $html = $this->withUnencryptedCookie(SetLocale::COOKIE, 'en')->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\p{Arabic}|(account|support|admin)\.[a-z_]+\.[a-z_]+/u', $html, $url);
            $this->withUnencryptedCookie(SetLocale::COOKIE, 'ar');
        }
    }

    public function test_the_account_menu_links_to_settings_and_support(): void
    {
        $this->signedIn($this->person)->get(route('home'))->assertOk()
            ->assertSee(route('account'), false)->assertSee(route('support.index'), false);
    }
}
