<?php

namespace App\Support\Pdf;

/** فقرة مشكّلة مرة واحدة، تُقسَّم أسطرًا على أي عرض دون إعادة تشكيل. */
class Paragraph
{
    /** فرق يُتجاهل، حتى لا ينكسر سطر بسبب تقريب الكسور. */
    private const TOLERANCE = 0.01;

    /** @var list<int> عرض كل حرف بوحدات الخط، والمدموج في رسم سابق عرضه صفر. */
    private array $advances;

    /** @var array<int, true> مواضع يجوز القطع بعدها. */
    private array $breaks = [];

    /**
     * @param  list<string>  $chars
     * @param  list<array{start: int, end: int, level: int, font: Font, color: string, glyphs: list<array{int, int, int, int, int, ?int}>}>  $runs
     */
    public function __construct(private array $chars, private array $runs, private TextStyle $style)
    {
        $this->advances = array_fill(0, count($chars), 0);

        foreach ($runs as $run) {
            foreach ($run['glyphs'] as $glyph) {
                $this->advances[$glyph[1]] += $glyph[2];
            }
        }

        foreach ($chars as $i => $char) {
            if (isset($chars[$i + 1]) && self::breaksBetween($chars[$i - 1] ?? '', $char, $chars[$i + 1])) {
                $this->breaks[$i] = true;
            }
        }
    }

    /** عرض النص كله في سطر واحد. */
    public function naturalWidth(): float
    {
        return $this->millimetres(array_sum($this->advances));
    }

    /** عرض أطول كلمة. */
    public function longestWord(): float
    {
        $longest = $width = 0;

        foreach ($this->advances as $i => $advance) {
            $width += $this->isSpace($i) ? 0 : $advance;
            $longest = max($longest, $width);
            $width = isset($this->breaks[$i]) ? 0 : $width;
        }

        return $this->millimetres($longest);
    }

    /** @return list<Line> */
    public function lines(float $width): array
    {
        $limit = ($width + self::TOLERANCE) * 1000 / $this->style->size();
        $lines = [];
        $start = 0;
        $count = count($this->chars);

        while ($start < $count) {
            $end = $this->lineEnd($start, $limit);
            $lines[] = $this->line($start, $end);
            $start = $end;

            while ($start < $count && $this->isSpace($start)) {
                $start++;
            }
        }

        return $lines === [] ? [new Line([], 0)] : $lines;
    }

    private function lineEnd(int $start, float $limit): int
    {
        $width = 0;
        $break = null;
        $count = count($this->chars);

        for ($i = $start; $i < $count; $i++) {
            $width += $this->advances[$i];

            // المسافة في آخر السطر لا تُحسب من عرضه.
            if ($width > $limit && $i > $start && ! $this->isSpace($i)) {
                return $break ?? $this->splitWord($start, $i);
            }

            $break = isset($this->breaks[$i]) ? $i + 1 : $break;
        }

        return $count;
    }

    /** كلمة أطول من السطر تُقطع حيث انتهى، دون فصل حرف مدموج أو تشكيل عن حرفه. */
    private function splitWord(int $start, int $end): int
    {
        while ($end > $start + 1 && $this->advances[$end] === 0) {
            $end--;
        }

        return $end;
    }

    private function line(int $start, int $end): Line
    {
        while ($end > $start && $this->isSpace($end - 1)) {
            $end--;
        }

        $runs = array_values(array_filter($this->runs, fn (array $run) => $run['start'] < $end && $run['end'] > $start));
        $pieces = [];
        $pen = 0;

        foreach (Bidi::visualOrder(array_column($runs, 'level')) as $index) {
            $run = $runs[$index];
            $glyphs = array_filter($run['glyphs'], fn (array $glyph) => $glyph[1] >= $start && $glyph[1] < $end);
            [$placed, $width] = self::spread($run['level'] % 2 === 1 ? array_reverse($glyphs) : $glyphs);
            $pieces[] = ['font' => $run['font'], 'style' => $this->style, 'color' => $run['color'], 'x' => $this->millimetres($pen), 'glyphs' => $placed];
            $pen += $width;
        }

        return new Line($pieces, $this->millimetres($pen));
    }

    /** @return array{list<array{int, int, int, ?int}>, int} الرسم وموضعه من أول المقطع وارتفاعه وبديله الفارغ إن كان تشكيلًا، ثم عرض المقطع. */
    private static function spread(array $glyphs): array
    {
        $pen = 0;
        $placed = [];

        foreach ($glyphs as [$glyph, , $advance, $x, $y, $ghost]) {
            $placed[] = [$glyph, $pen + $x, $y, $ghost];
            $pen += $advance;
        }

        return [$placed, $pen];
    }

    private function millimetres(float $units): float
    {
        return $units * $this->style->size() / 1000;
    }

    private function isSpace(int $i): bool
    {
        return $this->chars[$i] === ' ';
    }

    /** بعد المسافة، وبعد الشرطة أو المائلة بين حرفين. الأرقام والتواريخ لا تُقطع. */
    private static function breaksBetween(string $before, string $char, string $after): bool
    {
        if ($char === ' ') {
            return $after !== ' ';
        }

        return in_array($char, ['-', '/', '–', '—'], true)
            && preg_match('/^\p{L}\p{L}$/u', $before.$after) === 1;
    }
}
