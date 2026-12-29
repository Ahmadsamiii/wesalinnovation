<?php

namespace App\Support\Pdf\Blocks;

use App\Support\Pdf\Canvas;
use App\Support\Pdf\Column;
use App\Support\Pdf\Layout;
use App\Support\Pdf\TextStyle;
use App\Support\Pdf\Theme;

/** عنوان داخل ملحق، بشرطة مائلة صغيرة. */
class SubHeading extends Block
{
    private const SLASH = [1.1, 4.6];

    private const GAP = 2;

    private TextStyle $style;

    private array $lines;

    public function __construct(string $title, ?string $number, Layout $layout)
    {
        $this->style = new TextStyle(700, 11.6, 1.8);
        $this->lines = $layout->type->text(trim($number.' '.$title), $this->style)->balanced($layout->width - self::SLASH[0] - self::GAP);
    }

    public function height(): float
    {
        return count($this->lines) * $this->style->lineHeight();
    }

    public function marginTop(): float
    {
        return 5;
    }

    public function marginBottom(): float
    {
        return 2;
    }

    public function leadsNext(): bool
    {
        return true;
    }

    public function draw(Canvas $canvas, Column $column, float $top): void
    {
        [$width, $height] = self::SLASH;
        $box = [$column->x(0, $width), $top + ($this->style->lineHeight() - $height) / 2, $width, $height];
        $canvas->slanted($box, fn (Canvas $canvas, array $area) => $canvas->fill($area, Theme::LILAC));
        $column->inner($width + self::GAP)->write($canvas, $this->lines, $this->style, $top);
    }
}
