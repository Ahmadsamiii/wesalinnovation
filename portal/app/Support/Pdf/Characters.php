<?php

namespace App\Support\Pdf;

use Normalizer;

/** تهيئة النص قبل رسمه: ما له مقابل بالمعنى نفسه يُحوَّل إليه، وما لا مقابل له يبقى كما هو ليُكشف. */
class Characters
{
    public const BLANK_DOTS = '................................';

    private const PLACEHOLDER = '/\{\{\s*\w+\s*\}\}/u';

    /** حروف تحكم بلا رسم، والاتجاه يُحسب بدونها. */
    private const INVISIBLE = '/[\x{00}-\x{09}\x{0B}-\x{1F}\x{7F}-\x{9F}\x{AD}\x{200B}\x{2060}-\x{206F}\x{202A}-\x{202E}\x{FE00}-\x{FE0F}\x{FEFF}]/u';

    /** فواصل الأسطر على اختلافها، ومنها فاصل السطر داخل الفقرة في Word. */
    private const LINE_BREAKS = '/\r\n|[\r\x{0B}\x{0C}\x{85}\x{2028}\x{2029}]/u';

    private const WIDE_SPACES = '/[\t\x{2000}-\x{2006}\x{2008}\x{200A}\x{205F}\x{3000}]/u';

    /** أشكال العرض العربية، والحروف اللاتينية المدمجة والعريضة. */
    private const PRESENTATION_FORMS = '/[\x{FB00}-\x{FB06}\x{FB50}-\x{FD3D}\x{FD50}-\x{FDFF}\x{FE70}-\x{FEFC}\x{FF01}-\x{FF5E}]+/u';

    /** بدائل بالمعنى نفسه. المسافات والشرطات التي لا ينقسم عندها السطر في Shaper. */
    private const EQUIVALENTS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٫' => '.', '٬' => ',', '⁄' => '/', '∕' => '/', "\u{2010}" => '-', "\u{2012}" => '–', "\u{2015}" => '—',
        '′' => "'", '″' => '"', 'ʼ' => '’', 'ʻ' => '‘', '‛' => '‘', '‟' => '“',
        '㎡' => 'm²', '㎥' => 'm³', "\u{B5}" => 'μ', '∙' => '·', '⋅' => '·', '⋯' => '…',
        '⩾' => '≥', '≧' => '≥', '⩽' => '≤', '≦' => '≤', '➔' => '→', '➜' => '→', '⟶' => '→', '⟵' => '←',
        '✔' => '✓', '✅' => '✓', '✕' => '✗', '✖' => '✗', '✘' => '✗', '❌' => '✗', '□' => '☐', '▪' => '■', '◦' => '○', '⚫' => '●',
        "\u{F0B7}" => '•', "\u{F0A7}" => '■',
    ];

    public static function clean(string $text): string
    {
        $text = Normalizer::normalize(self::readable($text), Normalizer::FORM_C);
        $text = preg_replace_callback(self::PRESENTATION_FORMS, fn (array $found) => Normalizer::normalize($found[0], Normalizer::FORM_KC), $text);
        $text = preg_replace([self::LINE_BREAKS, self::WIDE_SPACES], ["\n", ' '], strtr($text, self::EQUIVALENTS));
        $text = preg_replace([self::INVISIBLE, self::PLACEHOLDER, '/ {2,}/'], ['', self::BLANK_DOTS, ' '], $text);

        return trim($text, "\n");
    }

    /** ترميز تالف يصير علامة لا يرسمها الخط، فيُكشف ولا يتحول إلى علامة استفهام. */
    private static function readable(string $text): string
    {
        if (mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }

        $before = mb_substitute_character();
        mb_substitute_character(0xFFFD);
        $text = mb_scrub($text, 'UTF-8');
        mb_substitute_character($before);

        return $text;
    }
}
