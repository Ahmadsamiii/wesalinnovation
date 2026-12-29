<?php

namespace App\Support\Pdf;

/** شكل نص: الوزن، والحجم بالنقطة، ونسبة ارتفاع السطر، واللون. المقاسات المحسوبة بالمليمتر. */
readonly class TextStyle
{
    private const POINT = 25.4 / 72;

    /** نقطتا الصاعد والنازل حول منتصف السطر. */
    private const BASELINE = (Font::ASCENT - Font::DESCENT) / 2000;

    public function __construct(
        public int $weight,
        public float $points,
        public float $leading,
        public string $color = Theme::INK,
    ) {}

    public function size(): float
    {
        return $this->points * self::POINT;
    }

    public function lineHeight(): float
    {
        return $this->size() * $this->leading;
    }

    /** بُعد خط الكتابة عن أعلى السطر. */
    public function baseline(): float
    {
        return $this->lineHeight() / 2 + $this->size() * self::BASELINE;
    }

    public function colored(string $color): self
    {
        return new self($this->weight, $this->points, $this->leading, $color);
    }

    public function weighing(int $weight): self
    {
        return new self($weight, $this->points, $this->leading, $this->color);
    }
}
