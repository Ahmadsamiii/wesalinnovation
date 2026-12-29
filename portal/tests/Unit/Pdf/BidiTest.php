<?php

namespace Tests\Unit\Pdf;

use App\Support\Pdf\Bidi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BidiTest extends TestCase
{
    /** ترتيب الحروف كما تُرى من اليسار. */
    #[DataProvider('texts')]
    public function test_text_is_ordered_as_it_is_read(string $text, bool $rtl, string $visual): void
    {
        $chars = mb_str_split($text);
        $levels = Bidi::levels($chars, $rtl);
        $mirrored = Bidi::mirror($chars);
        $seen = array_map(fn (int $i) => $levels[$i] % 2 === 1 ? $mirrored[$i] : $chars[$i], Bidi::visualOrder($levels));

        $this->assertSame($visual, implode('', $seen));
    }

    /** @return array<string, array{string, bool, string}> */
    public static function texts(): array
    {
        return [
            'arabic only' => ['عقد', true, 'دقع'],
            'number' => ['مدة 30 يوم', true, 'موي 30 ةدم'],
            'thousands and decimals' => ['قيمة 1,234.50 ريال', true, 'لاير 1,234.50 ةميق'],
            'brackets around a number' => ['الملحق (1).', true, '.(1) قحلملا'],
            'latin in brackets' => ['ترخيص (MIT) مفتوح', true, 'حوتفم (MIT) صيخرت'],
            'email then arabic' => ['بريد a.b@example.sa أو', true, 'وأ a.b@example.sa ديرب'],
            'slash between latin words' => ['مثل Laravel/PHP هنا', true, 'انه Laravel/PHP لثم'],
            'phone in groups' => ['هاتف +966 55 000 0000 هنا', true, 'انه +966 55 000 0000 فتاه'],
            'contract number' => ['رقم WI-C-2027-0001', true, 'WI-C-2027-0001 مقر'],
            // العلامة تنقلب كما في المتصفح، فتبقى «الأكبر» مفتوحة نحو ما قبلها.
            'comparison' => ['التوفر ≥ 99 يوم', true, 'موي 99 ≤ رفوتلا'],
            'quotes' => ['«عقد»', true, '«دقع»'],
            'arabic inside english' => ['Sample (جهة تجريبية), number 10', false, 'Sample (ةيبيرجت ةهج), number 10'],
            'empty' => ['', true, ''],
        ];
    }
}
