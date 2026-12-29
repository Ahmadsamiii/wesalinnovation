<?php

namespace App\Support\Pdf;

/** عمود كتابة. المسافات فيه من جهة بداية القراءة: اليمين في العربية واليسار في الإنجليزية. */
readonly class Column
{
    public function __construct(public float $left, public float $width, public bool $rtl) {}

    /** الحافة اليسرى لشيء عرضه $width يبعد $offset عن بداية العمود. */
    public function x(float $offset, float $width): float
    {
        return $this->rtl ? $this->left + $this->width - $offset - $width : $this->left + $offset;
    }

    public function inner(float $offset, ?float $width = null): self
    {
        $width ??= $this->width - $offset;

        return new self($this->x($offset, $width), $width, $this->rtl);
    }

    /** @param list<Line> $lines */
    public function write(Canvas $canvas, array $lines, TextStyle $style, float $top): void
    {
        foreach ($lines as $i => $line) {
            $canvas->text($line, $this->x(0, $line->width), $top + $i * $style->lineHeight() + $style->baseline());
        }
    }

    /** @param list<Line> $lines */
    public function writeCentered(Canvas $canvas, array $lines, TextStyle $style, float $top): void
    {
        foreach ($lines as $i => $line) {
            $x = $this->left + ($this->width - $line->width) / 2;
            $canvas->text($line, $x, $top + $i * $style->lineHeight() + $style->baseline());
        }
    }
}
