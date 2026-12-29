<?php

namespace App\Support\Pdf\Blocks;

use App\Support\Pdf\Canvas;
use App\Support\Pdf\Column;

/** جدول يمتد على صفحات: يتكرر رأسه، ولا يبقى عنوان مرحلة وحده آخر الصفحة. */
class Table extends Block
{
    /** صف أطول من هذا يُقسَّم بين صفحتين بدل ترك فراغ كبير قبله. */
    private const TALL_ROW = 90;

    /** @param list<TableRow> $rows */
    public function __construct(private ?TableRow $head, private array $rows) {}

    public function height(): float
    {
        return $this->headHeight() + array_sum(array_map(fn (TableRow $row) => $row->height(), $this->rows)) + TableRow::BORDER;
    }

    public function marginBottom(): float
    {
        return 3;
    }

    public function leadingHeight(): float
    {
        $height = $this->headHeight() + TableRow::BORDER;

        foreach ($this->rows as $row) {
            $height += min($row->height(), self::TALL_ROW);

            if (! $row->band) {
                break;
            }
        }

        return $height;
    }

    public function split(float $room): ?array
    {
        $room -= $this->headHeight() + TableRow::BORDER;
        $fits = 0;

        foreach ($this->rows as $row) {
            if ($row->height() > $room) {
                break;
            }

            $room -= $row->height();
            $fits++;
        }

        if (($this->rows[$fits] ?? null)?->height() > self::TALL_ROW && $parts = $this->rows[$fits]->split($room)) {
            return $this->cut([...array_slice($this->rows, 0, $fits), $parts[0]], [$parts[1], ...array_slice($this->rows, $fits + 1)]);
        }

        while ($fits > 0 && $this->rows[$fits - 1]->band) {
            $fits--;
        }

        return $fits === 0 ? null : $this->cut(array_slice($this->rows, 0, $fits), array_slice($this->rows, $fits));
    }

    public function draw(Canvas $canvas, Column $column, float $top): void
    {
        foreach ($this->head === null ? $this->rows : [$this->head, ...$this->rows] as $row) {
            $row->draw($canvas, $column, $top);
            $top += $row->height();
        }
    }

    /** @return array{self, self} */
    private function cut(array $first, array $rest): array
    {
        return [new self($this->head, $first), new self($this->head, $rest)];
    }

    private function headHeight(): float
    {
        return $this->head?->height() ?? 0;
    }
}
