<?php

namespace Tests\Unit\Pdf;

use App\Support\Pdf\Font;
use App\Support\Pdf\Shaper;
use App\Support\Pdf\UnsupportedText;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ShaperTest extends TestCase
{
    /** المرجع مكتبة harfbuzz التي ترسم بها المتصفحات، ونتائجها محفوظة في harfbuzz.json. */
    public function test_glyphs_and_positions_match_harfbuzz(): void
    {
        $shaper = new Shaper;
        $fonts = [];

        foreach (json_decode(file_get_contents(__DIR__.'/harfbuzz.json'), true) as $case) {
            $font = $fonts[$case['weight']] ??= new Font($case['weight']);
            $glyphs = array_map(
                fn (array $row) => [$row[0], $row[2], $row[3], $row[4]],
                $shaper->shape(mb_str_split($case['text']), $font, $case['rtl']),
            );

            $this->assertSame($case['glyphs'], $glyphs, $case['text']);
        }
    }

    public function test_a_wide_gap_inside_a_word_stays_below_a_space(): void
    {
        $font = new Font(400);

        foreach ((new Shaper)->shape(mb_str_split('تاريخ'), $font, true) as $row) {
            $this->assertLessThan(100, $row[2] - $font->width($row[0]));
        }
    }

    public function test_a_character_without_a_drawing_stops_shaping(): void
    {
        try {
            (new Shaper)->shape(mb_str_split('عقد 漢 😀 漢'), new Font(400), true);
            $this->fail('No error for a character the font lacks.');
        } catch (UnsupportedText $error) {
            $this->assertSame(['漢', '😀'], $error->characters);
        }
    }

    /** حرف في جدول الخط ورسمه فارغ يختفي من العقد كأنه لم يُكتب. */
    #[TestWith([400])]
    #[TestWith([500])]
    #[TestWith([700])]
    #[TestWith([900])]
    public function test_every_known_character_has_a_drawing(int $weight): void
    {
        $program = file_get_contents(resource_path("pdf/thmanyah-{$weight}.cff"));
        $start = (require resource_path("pdf/thmanyah-{$weight}.php"))['charstrings'];
        $blank = [];

        foreach ((require resource_path('pdf/shaping.php'))['cmap'] as $code => $glyph) {
            [$from, $to] = array_values(unpack('N2', $program, $start + 3 + 4 * $glyph));

            // رسم فارغ: العرض وأمر النهاية وحدهما.
            if ($to - $from < 8 && $code > 0x20) {
                $blank[] = mb_chr($code);
            }
        }

        $this->assertSame([], $blank);
    }
}
