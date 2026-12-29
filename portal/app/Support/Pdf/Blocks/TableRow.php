<?php

namespace App\Support\Pdf\Blocks;

use App\Support\Pdf\Canvas;
use App\Support\Pdf\Column;
use App\Support\Pdf\Line;
use App\Support\Pdf\TextStyle;
use App\Support\Pdf\Theme;

/** صف في جدول، خلاياه مقسّمة أسطرًا على عرض أعمدتها. */
class TableRow
{
    public const BORDER = 0.25;

    public const PADDING_X = 2.4;

    private const PADDING_Y = 1.6;

    /** أقل ما يبقى من الصف الطويل على كل صفحة. */
    private const KEPT_LINES = 3;

    /**
     * @param  list<array{width: float, lines: list<Line>, style: TextStyle, fill: ?string}>  $cells
     * @param  bool  $band  صف عنوان مرحلة.
     */
    public function __construct(private array $cells, public readonly bool $band = false) {}

    public function height(): float
    {
        return $this->lineCount() * Theme::cell()->lineHeight() + 2 * self::PADDING_Y + self::BORDER;
    }

    /** @return ?array{self, self} */
    public function split(float $room): ?array
    {
        $fits = (int) floor(($room - 2 * self::PADDING_Y - self::BORDER) / Theme::cell()->lineHeight());
        $fits = min($fits, $this->lineCount() - self::KEPT_LINES);

        if ($fits < self::KEPT_LINES) {
            return null;
        }

        return [$this->slice(0, $fits), $this->slice($fits, null)];
    }

    public function draw(Canvas $canvas, Column $column, float $top): void
    {
        $offset = 0;

        foreach ($this->cells as $cell) {
            $box = [$column->x($offset, $cell['width']), $top + self::BORDER / 2, $cell['width'], $this->height()];

            if ($cell['fill'] !== null) {
                $canvas->fill($box, $cell['fill']);
            }

            $canvas->stroke($box, Theme::TABLE_RULE, self::BORDER);
            $column->inner($offset + self::PADDING_X, $cell['width'] - 2 * self::PADDING_X)
                ->write($canvas, $cell['lines'], $cell['style'], $top + self::BORDER + self::PADDING_Y);
            $offset += $cell['width'];
        }
    }

    private function slice(int $start, ?int $length): self
    {
        return new self(array_map(fn (array $cell) => [
            ...$cell, 'lines' => array_slice($cell['lines'], $start, $length),
        ], $this->cells), $this->band);
    }

    private function lineCount(): int
    {
        return max(1, ...array_map(fn (array $cell) => count($cell['lines']), $this->cells));
    }
}
