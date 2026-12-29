<?php

namespace App\Support\Pdf;

/** نص من فقرة أو أكثر، يعرف عرضه ويُقسَّم أسطرًا. */
class ShapedText
{
    private const BALANCE_STEPS = 12;

    /** @param list<Paragraph> $paragraphs */
    public function __construct(private array $paragraphs, public readonly TextStyle $style) {}

    public function naturalWidth(): float
    {
        return max(array_map(fn (Paragraph $paragraph) => $paragraph->naturalWidth(), $this->paragraphs));
    }

    public function longestWord(): float
    {
        return max(array_map(fn (Paragraph $paragraph) => $paragraph->longestWord(), $this->paragraphs));
    }

    /** @return list<Line> */
    public function lines(float $width): array
    {
        return array_merge(...array_map(fn (Paragraph $paragraph) => $paragraph->lines($width), $this->paragraphs));
    }

    /** أسطر متقاربة الطول للعناوين، فلا تنزل كلمة وحدها في السطر الأخير. @return list<Line> */
    public function balanced(float $width): array
    {
        $lines = $this->lines($width);

        if (count($lines) < 2) {
            return $lines;
        }

        $low = max($width / 2, min($width, $this->longestWord()));
        $high = $width;

        for ($i = 0; $i < self::BALANCE_STEPS; $i++) {
            $middle = ($low + $high) / 2;
            count($this->lines($middle)) > count($lines) ? $low = $middle : $high = $middle;
        }

        return $this->lines($high);
    }
}
