<?php

namespace App\Support\Pdf;

/** مواضع الرسوم: تقريب أزواج الحروف، وتعليق التشكيل على حرفه أو على تشكيل قبله. */
class Positioner
{
    /**
     * الخط يباعد بين «ر» و«ي» بأكثر من عُشر حجمه، وبعض البرامج تقرأ هذا الفراغ مسافة فتنقسم
     * الكلمة عند البحث. الحد يمنع ذلك بفرق لا تلحظه العين.
     */
    private const MAX_GAP = 95;

    /** @var list<array{int, int, int, int, int}> */
    private array $placed = [];

    /**
     * @param  array<int, int>  $marks
     * @param  list<array<int, int>>  $sets
     */
    public function __construct(private array $marks, private array $sets) {}

    /**
     * @param  list<int>  $glyphs
     * @param  list<int>  $clusters
     */
    public function place(array $glyphs, array $clusters, Font $font): array
    {
        $this->placed = [];

        foreach ($glyphs as $i => $glyph) {
            $this->placed[] = [$glyph, $clusters[$i], $font->width($glyph), 0, 0];
        }

        foreach ($font->adjustments() as [$kind, $skipMarks, $body]) {
            $kind === 'PairPos' ? $this->pairs($body, $skipMarks) : $this->context($body, $font);
        }

        foreach ($this->placed as $i => $row) {
            if (isset($this->marks[$row[0]])) {
                $this->placed[$i][2] = 0;
            }
        }

        $this->attach($font);

        return $this->placed;
    }

    private function pairs(array $tables, bool $skipMarks): void
    {
        $count = count($this->placed);

        for ($i = 0; $i < $count - 1; $i++) {
            $next = $i + 1;

            while ($skipMarks && $next < $count && isset($this->marks[$this->placed[$next][0]])) {
                $next++;
            }

            if ($next === $count || ($skipMarks && isset($this->marks[$this->placed[$i][0]]))) {
                continue;
            }

            $value = self::pairValue($tables, $this->placed[$i][0], $this->placed[$next][0]);

            if ($value !== null) {
                $excess = max(0, $value[0] - self::MAX_GAP);
                $this->placed[$i][2] += $value[0] - $excess;
                $this->placed[$i][3] += min($value[1], self::MAX_GAP);
            }
        }
    }

    /** أول جدول يحوي الزوج يُؤخذ ولا يُنظر في غيره. */
    private static function pairValue(array $tables, int $first, int $second): ?array
    {
        foreach ($tables as $table) {
            if ($table[0] === 'glyphs' && isset($table[1][$first][$second])) {
                return $table[1][$first][$second];
            }

            if ($table[0] === 'classes' && isset($table[1][$first])) {
                return $table[3][$table[1][$first]][$table[2][$second] ?? 0] ?? null;
            }
        }

        return null;
    }

    /** نقل رسم واحد بحسب ما حوله، وكل قواعد الخط من هذا النوع تتجاوز التشكيل. */
    private function context(array $body, Font $font): void
    {
        foreach ($this->placed as $i => $row) {
            foreach ($body[$row[0]] ?? [] as [$before, $input, $after, $records]) {
                $matched = $this->match($i, $input, 1);

                if ($matched === null || $this->match(end($matched), $after, 1) === null || $this->match($i, $before, -1) === null) {
                    continue;
                }

                foreach ($records as [$position, $lookup]) {
                    $value = $font->singleAdjustment($lookup, $this->placed[$matched[$position]][0]);
                    $this->placed[$matched[$position]][2] += $value[0];
                    $this->placed[$matched[$position]][3] += $value[1];
                    $this->placed[$matched[$position]][4] += $value[2];
                }

                break;
            }
        }
    }

    /** @return ?list<int> */
    private function match(int $i, array $sets, int $direction): ?array
    {
        $matched = [$i];

        foreach ($sets as $set) {
            do {
                $i += $direction;
            } while (isset($this->placed[$i], $this->marks[$this->placed[$i][0]]));

            if (! isset($this->placed[$i], $this->sets[$set][$this->placed[$i][0]])) {
                return null;
            }

            $matched[] = $i;
        }

        return $matched;
    }

    /** التشكيل الذي يلي تشكيلًا يُعلَّق عليه إن عرّف الخط موضعه، وإلا فعلى الحرف نفسه. */
    private function attach(Font $font): void
    {
        $base = null;

        foreach ($this->placed as $i => $row) {
            if (! isset($this->marks[$row[0]])) {
                $base = $i;

                continue;
            }

            if ($base === null) {
                continue;
            }

            $offset = $font->anchor('MarkMarkPos', $row[0], $this->placed[$i - 1][0]);
            $target = $offset === null ? $base : $i - 1;
            $offset ??= $font->anchor('MarkBasePos', $row[0], $this->placed[$base][0]);

            if ($offset !== null) {
                $this->placed[$i][3] = $offset[0] + $this->placed[$target][3];
                $this->placed[$i][4] = $offset[1] + $this->placed[$target][4];
            }
        }
    }
}
