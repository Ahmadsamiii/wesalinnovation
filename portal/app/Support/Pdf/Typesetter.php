<?php

namespace App\Support\Pdf;

/** يحوّل النص إلى فقرات مشكّلة: تنظيف الحروف، ثم الاتجاه، ثم التشكيل بالخط. */
class Typesetter
{
    /** خانة لم تُعبأ: سلسلة نقاط، ومنها ما يحل محل رمز بقي من صيغة العقد. */
    private const BLANK = '/\.{8,}/u';

    private Shaper $shaper;

    /** @var array<int, Font> */
    private array $fonts = [];

    public function __construct(private bool $rtl)
    {
        $this->shaper = new Shaper;
    }

    /**
     * ما لا يستطيع الملف رسمه من نص، بعد التهيئة نفسها التي تسبق الرسم. يُسأل قبل إرسال العقد، لأن
     * الكاتب يتوقف بخطأ UnsupportedText إن وصله حرف منها.
     *
     * @return list<string> الحروف دون تكرار، بترتيب ورودها.
     */
    public static function unsupported(string $text): array
    {
        return Shaper::missing(mb_str_split(str_replace("\n", '', Characters::clean($text))));
    }

    /** @return array<int, Font> */
    public function fonts(): array
    {
        return $this->fonts;
    }

    public function shaper(): Shaper
    {
        return $this->shaper;
    }

    public function text(string $text, TextStyle $style): ShapedText
    {
        return $this->spans([[$text, $style->weight]], $style);
    }

    /** سطر واحد كامل مهما طال، ولو كان في النص فاصل أسطر. */
    public function line(string $text, TextStyle $style): Line
    {
        return $this->text(str_replace("\n", ' ', Characters::clean($text)), $style)->lines(PHP_INT_MAX)[0];
    }

    /** @param list<array{string, int}> $spans أجزاء من سطر واحد، ولكل جزء وزنه. */
    public function spans(array $spans, TextStyle $style): ShapedText
    {
        $lines = [[]];

        foreach ($spans as [$text, $weight]) {
            foreach (explode("\n", Characters::clean($text)) as $i => $part) {
                $i === 0 ?: $lines[] = [];
                $lines[array_key_last($lines)][] = [$part, $weight];
            }
        }

        return new ShapedText(array_map(fn (array $parts) => $this->paragraph($parts, $style), $lines), $style);
    }

    /** @param list<array{string, int}> $parts */
    private function paragraph(array $parts, TextStyle $style): Paragraph
    {
        $text = implode('', array_column($parts, 0));
        $chars = mb_str_split($text);
        $levels = Bidi::levels($chars, $this->startsRight($text));
        $runs = [];

        foreach ($this->segments($parts, $levels) as [$start, $end, $weight, $blank]) {
            $font = $this->fonts[$weight] ??= new Font($weight);
            $runs[] = [
                'start' => $start, 'end' => $end, 'level' => $levels[$start], 'font' => $font,
                'color' => $blank ? Theme::DOTS : $style->color,
                'glyphs' => $this->shape(array_slice($chars, $start, $end - $start), $start, $font, $levels[$start]),
            ];
        }

        return new Paragraph($chars, $runs, $style);
    }

    /** ما كله بلغة واحدة يأخذ اتجاهها، فيبقى البريد أو الاسم الأجنبي سليم الترتيب في وثيقة باللغة الأخرى. */
    private function startsRight(string $text): bool
    {
        $arabic = Bidi::hasRightToLeft($text);
        $latin = preg_match('/[A-Za-z]|^\+/', $text) === 1;

        return $arabic === $latin ? $this->rtl : $arabic;
    }

    /**
     * يقسم الفقرة حيث يتغيّر الاتجاه أو الوزن أو تبدأ خانة فارغة.
     *
     * @return list<array{int, int, int, bool}>
     */
    private function segments(array $parts, array $levels): array
    {
        $segments = [];
        $offset = 0;

        foreach ($parts as [$text, $weight]) {
            foreach (preg_split('/('.trim(self::BLANK, '/u').')/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $piece) {
                $blank = preg_match(self::BLANK, $piece) === 1;
                $end = $offset + mb_strlen($piece);

                for ($start = $offset; $offset < $end; $offset++) {
                    if ($offset + 1 === $end || $levels[$offset + 1] !== $levels[$start]) {
                        $segments[] = [$start, $offset + 1, $weight, $blank];
                        $start = $offset + 1;
                    }
                }
            }
        }

        return $segments;
    }

    private function shape(array $chars, int $start, Font $font, int $level): array
    {
        $glyphs = $this->shaper->shape($chars, $font, $level % 2 === 1);

        foreach ($glyphs as $i => $glyph) {
            $glyphs[$i][1] += $start;
        }

        return $glyphs;
    }
}
