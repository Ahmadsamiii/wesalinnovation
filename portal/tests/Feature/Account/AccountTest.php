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

    public function test_there_is_one_email_the_one_the_person_signs_in_with(): void
    {
        $this->signedIn($this->person)->get(route('account'))->assertOk()
            ->assertSee($this->person->email)->assertDontSee($this->person->personal_email)->assertDontSee($this->person->maskedInbox());
    }

    public function test_the_details_are_split_into_personal_and_work_information(): void
    {
        $this->person->update(['birth_date' => '1995-03-14', 'national_id' => '1012345678']);

        $this->signedIn($this->person)->get(route('account'))->assertOk()
            ->assertSeeInOrder(['المعلومات الشخصية', 'تاريخ الميلاد', '14 مارس 1995', 'رقم الهوية', '••••••5678', 'معلومات العمل', 'المنصب', 'محللة'])
            ->assertDontSee('1012345678');
        $this->assertSame('1012345678', $this->person->fresh()->national_id);
        $this->assertNotSame('1012345678', $this->person->getRawOriginal('national_id'));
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
