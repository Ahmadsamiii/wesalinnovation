<?php

namespace Tests\Unit\Pdf;

use App\Support\Pdf\Characters;
use App\Support\Pdf\Typesetter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CharactersTest extends TestCase
{
    /** @param list<string> $expected */
    #[DataProvider('texts')]
    public function test_only_what_cannot_be_drawn_is_listed(string $text, array $expected): void
    {
        $this->assertSame($expected, Typesetter::unsupported($text));
    }

    /** @return array<string, array{string, list<string>}> */
    public static function texts(): array
    {
        return [
            'comparison, arrows and powers' => ['التوفر ≥ 99% والمساحة ≤ 50 م² ثم → انتهى ۰۱۲ و10³ و100㎡', []],
            'turkish and polish names' => ['№ 7 İstanbul Şişli Ğğ Łódź', []],
            'marks and boxes' => ["✓ ✗ ☐ ☑ \u{2705} ● ○", []],
            'marks of arabic and quran brackets' => ['مُمَدَّدٌ ﴿نص﴾ ﷼ ﷲ ﻻ', []],
            'invisible characters, lines and blanks' => ["أول\u{200F}\u{200B}\u{FEFF}\r\nثان\u{2028}ثالث\t{{project}}\u{A0}.", []],
            'emoji, chinese and repeats' => ['عقد 😀 漢 😀 גa', ['😀', '漢', 'ג']],
            'empty drawings in the font' => ['¬ ƒ', ['¬', 'ƒ']],
            'broken encoding' => ["نص \xFF", ["\u{FFFD}"]],
            'empty' => ['', []],
        ];
    }

    #[DataProvider('equivalents')]
    public function test_equivalents_keep_the_meaning(string $text, string $expected): void
    {
        $this->assertSame($expected, Characters::clean($text));
    }

    /** @return array<string, array{string, string}> */
    public static function equivalents(): array
    {
        return [
            'zero alone' => ['0', '0'],
            'arabic amount' => ['١٬٥٠٠٫٥٠', '1,500.50'],
            'persian digits' => ['۰۱۲۳۴۵۶۷۸۹', '0123456789'],
            'powers stay powers' => ['10³ م²', '10³ م²'],
            'line break of word' => ["سطر\u{0B}آخر", "سطر\nآخر"],
            'fraction stays apart' => ['5⅓', '5⅓'],
        ];
    }
}
