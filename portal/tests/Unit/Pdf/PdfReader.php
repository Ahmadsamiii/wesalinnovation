<?php

namespace Tests\Unit\Pdf;

/** قارئ يكفي للاختبار: يفك التيارات، ويستخرج نص الصفحة بترتيب رسمه من جداول النص في الخطوط. */
class PdfReader
{
    public static function streams(string $pdf): string
    {
        return implode("\n", self::inflated($pdf));
    }

    /** @return list<string> نص كل صفحة، والكلمة العربية فيه مقلوبة لأن الرسوم مرتبة من اليسار. */
    public static function pages(string $pdf): array
    {
        $maps = self::unicodeMaps($pdf);
        $pages = [];

        foreach (self::inflated($pdf) as $stream) {
            // الصفحة وحدها تبدأ بتحويل القياس. العلامة المائية رسم مستقل.
            if (preg_match('/^2\.83465 0 0 -2\.83465 .* cm\n/', $stream) === 1) {
                $pages[] = self::pageText($stream, $maps);
            }
        }

        return $pages;
    }

    /** النص كما يظهر في pages(): كلماته بترتيبها المرئي. */
    public static function reversed(string $text): string
    {
        return implode('', array_reverse(mb_str_split($text)));
    }

    /** @return list<string> */
    private static function inflated(string $pdf): array
    {
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $found);

        return array_map(fn (string $data) => (string) @gzuncompress($data), $found[1]);
    }

    private static function pageText(string $stream, array $maps): string
    {
        $text = '';
        preg_match_all('/BT\n.*?\/F(\d+) .*?ET\n/s', $stream, $blocks, PREG_SET_ORDER);

        foreach ($blocks as [$block, $weight]) {
            preg_match_all('/<([0-9A-F]+)>/', $block, $hex);

            foreach (str_split(implode('', $hex[1]), 4) as $glyph) {
                // نص الحروف المدمجة يُقلب مع بقية الكلمة.
                $text .= self::reversed($maps[$weight][$glyph] ?? '');
            }

            $text .= "\n";
        }

        return str_replace("\u{200B}", '', $text);
    }

    /** @return array<string, array<string, string>> */
    private static function unicodeMaps(string $pdf): array
    {
        $maps = [];
        preg_match_all('/\/F(\d+) (\d+) 0 R/', $pdf, $fonts, PREG_SET_ORDER);

        foreach ($fonts as [, $weight, $id]) {
            preg_match("/\n{$id} 0 obj\n.*?\/ToUnicode (\d+) 0 R/s", $pdf, $map);
            preg_match("/\n{$map[1]} 0 obj\n.*?stream\n(.*?)\nendstream/s", $pdf, $stream);
            preg_match_all('/^<([0-9A-F]{4})> <([0-9A-F]+)>$/m', gzuncompress($stream[1]), $rows, PREG_SET_ORDER);

            foreach ($rows as [, $glyph, $text]) {
                $maps[$weight][$glyph] = mb_convert_encoding(hex2bin($text), 'UTF-8', 'UTF-16BE');
            }
        }

        return $maps;
    }
}
