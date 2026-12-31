<?php

namespace App\Support\Pdf\Blocks;

use App\Support\Pdf\Canvas;
use App\Support\Pdf\Column;
use App\Support\Pdf\Layout;
use App\Support\Pdf\Line;
use App\Support\Pdf\TextStyle;
use App\Support\Pdf\Theme;

/** فقرة، أو بند يسبقه رقمه في عمود مستقل. */
class Text extends Block
{
    /** فقرة أقصر من هذا لا تُقسَّم بين صفحتين. */
    private const KEPT_LINES = 7;

    /** أقل ما يبقى منها على كل جهة عند تقسيمها. */
    private const WIDOW_LINES = 2;

    private const NUMBER_WIDTH = 9;

    private const NUMBER_GAP = 2.5;

    private TextStyle $style;

    /** @var list<Line> */
    private array $lines;

    private ?Line $number = null;

    private float $numberWidth = 0;

    /** @param bool $leadsNext فقرة لا تُترك في صفحة وما بعدها في صفحة أخرى */
    public function __construct(string $text, ?string $number, Layout $layout, private bool $leadsNext = false)
    {
        $this->style = Theme::body();

        if ($number !== null) {
            $this->number = $layout->type->line($number, self::numberStyle());
            $this->numberWidth = max(self::NUMBER_WIDTH, $this->number->width) + self::NUMBER_GAP;
        }

        $this->lines = $layout->type->text($text, $this->style)->lines($layout->width - $this->numberWidth);
    }

    public function height(): float
    {
        return count($this->lines) * $this->style->lineHeight();
    }

    public function marginBottom(): float
    {
        return $this->numberWidth > 0 ? 1.5 : 2;
    }

    public function leadsNext(): bool
    {
        return $this->leadsNext;
    }

    public function leadingHeight(): float
    {
        return count($this->lines) < self::KEPT_LINES ? $this->height() : self::WIDOW_LINES * $this->style->lineHeight();
    }

    public function split(float $room): ?array
    {
        $fits = min((int) floor($room / $this->style->lineHeight()), count($this->lines) - self::WIDOW_LINES);

        if (count($this->lines) < self::KEPT_LINES || $fits < self::WIDOW_LINES) {
            return null;
        }

        $first = clone $this;
        $rest = clone $this;
        $first->lines = array_slice($this->lines, 0, $fits);
        $rest->lines = array_slice($this->lines, $fits);
        $rest->number = null;

        return [$first, $rest];
    }

    public function draw(Canvas $canvas, Column $column, float $top): void
    {
        if ($this->number !== null) {
            // الأرقام تبدأ من حافة واحدة في اللغتين، فيبقى بعدها عن النص متقاربًا.
            $canvas->text($this->number, $column->x(0, self::NUMBER_WIDTH), $top + $this->style->baseline());
        }

        $column->inner($this->numberWidth)->write($canvas, $this->lines, $this->style, $top);
    }

    private static function numberStyle(): TextStyle
    {
        return new TextStyle(700, 9.4, 1.8, Theme::VIOLET);
    }
}
