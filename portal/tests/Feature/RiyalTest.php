<?php

namespace Tests\Feature;

use App\Support\Contracts\Values;
use App\Support\Pdf\Bidi;
use App\Support\Pdf\Shaper;
use App\Support\Riyal;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

class RiyalTest extends TestCase
{
    public function test_an_amount_carries_the_sign_and_screen_readers_hear_its_name(): void
    {
        // علامة الاتجاه بعد الشعار تبقيه يسار الرقم حيث لا حرف عربي معه.
        $this->assertSame("46,000\u{A0}\u{20C1}\u{200F}", Values::money(4600000, 'ar'));
        $this->assertSame("\u{20C1}\u{A0}46,000", Values::money(4600000, 'en'));

        $this->assertSame("<b>\u{A0}", str_replace(['&lt;', '&gt;'], ['<', '>'], (string) Riyal::html("<b>\u{A0}")));
        $this->assertStringContainsString('<span role="img" aria-label="ريال سعودي">⃁</span>', (string) Riyal::html(Values::money(100, 'ar')));
        $this->assertStringContainsString('images/mail/riyal.png" width="13" height="14" alt="ريال سعودي"', (string) Riyal::mail(Values::money(100, 'ar')));
        $this->assertSame("1\u{A0}ريال سعودي\u{200F}", Riyal::words(Values::money(100, 'ar')));
        $this->assertFileExists(public_path('images/mail/riyal.png'));
        $this->assertFileExists(public_path('fonts/riyal.woff2'));
    }

    public function test_a_typed_amount_keeps_the_sign_left_and_contract_text_keeps_its_length(): void
    {
        $this->assertStringEndsWith("</span>\u{200F}", (string) Riyal::typed("25,000 \u{20C1}"));
        $this->assertStringNotContainsString("\u{200F}", (string) Riyal::typed("\u{20C1}\u{A0}25,000"));

        $text = "قيمة العقد 25,000 \u{20C1} & أكثر";
        $this->assertSame($text, html_entity_decode(strip_tags((string) Riyal::html($text))));
        $this->assertStringContainsString('aria-label="SAR"', (string) Riyal::html($text, 'en'));
    }

    public function test_contracts_draw_the_sign_left_of_the_number_in_both_languages(): void
    {
        $this->assertSame([], Shaper::missing([Riyal::SIGN]));

        foreach (['ar' => true, 'en' => false] as $locale => $rtl) {
            $chars = mb_str_split(Values::money(100, $locale));
            $drawn = array_map(fn (int $at): string => $chars[$at], Bidi::visualOrder(Bidi::levels($chars, $rtl)));
            $this->assertLessThan(array_search('1', $drawn, true), array_search(Riyal::SIGN, $drawn, true), $locale);
        }
    }

    public function test_no_text_of_the_portal_spells_the_currency_beside_an_amount(): void
    {
        foreach (['ar', 'en'] as $locale) {
            foreach (['portal', 'projects', 'contracts', 'contract_mail', 'contract_pdf', 'admin', 'notices'] as $file) {
                foreach (array_filter(Lang::get($file, [], $locale) ?: [], is_array(...)) as $texts) {
                    $this->assertDoesNotMatchRegularExpression('/ريال|\bSAR\b|riyal/iu', implode("\n", Arr::flatten($texts)), "$locale.$file");
                }
            }
        }
    }
}
