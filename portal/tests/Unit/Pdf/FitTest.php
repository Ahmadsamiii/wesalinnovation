<?php

namespace Tests\Unit\Pdf;

use App\Support\Pdf\Fit;
use App\Support\Pdf\TextStyle;
use App\Support\Pdf\Typesetter;
use App\Support\Verification\Mark;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** الرقم والتاريخ تحت رمز QR بعرضه بالضبط، ويتغير حجم الخط ولا يتغير النص. */
class FitTest extends TestCase
{
    #[DataProvider('texts')]
    public function test_the_line_has_exactly_the_width_asked_and_keeps_its_text(string $text, bool $rtl, int $weight): void
    {
        $type = new Typesetter($rtl);

        foreach ([24.0, 25.4, 40.0] as $width) {
            $fit = Fit::line($type, $text, new TextStyle($weight, 7, 1.5), $width);

            $this->assertEqualsWithDelta($width, $fit['line']->width, 0.02, $text);
            $this->assertEqualsWithDelta($width, $type->line($text, $fit['style'])->width, 0.02, $text);
        }
    }

    /** @return array<string, array{string, bool, int}> */
    public static function texts(): array
    {
        return [
            'verification code' => ['ZWX8Q-VWB4Z', true, 700],
            'longest wide letters' => ['WMWMW-MWMWM', false, 700],
            'contract number' => ['WI-C-2027-0001', true, 700],
            'service number' => ['WI-S-2027-0001', false, 700],
            'arabic date' => ['27 ديسمبر، 2026م', true, 500],
            'short arabic date' => ['3 مايو، 2027م', true, 500],
            'english date' => ['27 December, 2026', false, 500],
            'short english date' => ['3 May, 2027', false, 500],
        ];
    }

    public function test_the_page_sizes_make_the_number_and_the_date_as_wide_as_the_code(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $mark = ['number' => 'ZWX8Q-VWB4Z', 'date' => Mark::date(now(), $locale)];
            $sizes = Mark::sizes($mark, $locale);
            $type = new Typesetter($locale === 'ar');

            foreach (['number' => 700, 'date' => 500] as $key => $weight) {
                $line = $type->line($mark[$key], new TextStyle($weight, $sizes[$key] * 72 / 96, 1.5));

                $this->assertEqualsWithDelta(96, $line->width * 96 / 25.4, 0.5, $locale.$key);
            }
        }
    }
}
