<?php

namespace App\Support\Pdf\Blocks;

use App\Support\Pdf\Layout;
use App\Support\Pdf\ShapedText;
use App\Support\Pdf\TextStyle;
use App\Support\Pdf\Theme;

/** يبني الجدول من بيانات الوثيقة، ويوزع عرضه على الأعمدة بحسب محتواها كما يفعل المتصفح. */
class TableBuilder
{
    /** كلمة أطول من هذا تُقطع في خليتها، فلا تضيّق بقية الأعمدة. */
    private const LONG_WORD = 45;

    private int $columns;

    /** @var list<float> */
    private array $widths = [];

    public function __construct(private Layout $layout) {}

    /** @param array{head?: list<string>, rows?: list<list<string>>, widths?: ?list<?float>, bands?: ?list<int>, together?: bool, whole?: bool} $table */
    public function build(array $table): Table
    {
        $head = array_values($table['head'] ?? []);
        $rows = array_map(array_values(...), array_values($table['rows'] ?? []));
        // المرحلة عنوان وقيمة. صف فيه أكثر منهما يُرسم صفًا عاديًا، فلا تسقط منه خلية.
        $bands = array_filter(array_flip($table['bands'] ?? []), fn (int $i) => count($rows[$i] ?? []) <= 2, ARRAY_FILTER_USE_KEY);
        $this->columns = max(1, count($head), ...array_map(count(...), $rows));

        // جدول من عمودين: الأول اسم البند والثاني قيمته، فيُميَّز الأول.
        $styles = array_fill(0, $this->columns, [Theme::cell(), null]);
        $styles[0] = $this->columns === 2 ? [Theme::cell(700), Theme::TINT_LIGHT] : $styles[0];
        $banded = array_fill(0, $this->columns, [Theme::cell(700), Theme::TINT]);

        $shapedHead = $head === [] ? null : $this->shape($head, $banded);
        $shaped = array_map(fn (array $row, int $i) => $this->shape($row, isset($bands[$i]) ? $banded : $styles), $rows, array_keys($rows));
        $sized = array_values(array_diff_key($shaped, $bands));

        foreach (array_intersect_key($shaped, $bands) as $band) {
            // قيمة المرحلة في العمود الأخير، فتُحسب في عرضه.
            $sized[] = isset($band[1]) ? [$this->columns - 1 => $band[1]] : [];
        }

        $this->widths = $this->columnWidths($shapedHead === null ? $sized : [$shapedHead, ...$sized], $table['widths'] ?? []);

        return new Table(
            $shapedHead === null ? null : $this->row($shapedHead, $banded),
            array_map(fn (array $row, int $i) => isset($bands[$i]) ? $this->band($row, $banded) : $this->row($row, $styles), $shaped, array_keys($shaped)),
            $table['together'] ?? false,
            $table['whole'] ?? false,
        );
    }

    /**
     * @param  list<array{TextStyle, ?string}>  $styles
     * @return list<ShapedText>
     */
    private function shape(array $cells, array $styles): array
    {
        return array_map(fn (mixed $cell, int $i) => $this->layout->type->text((string) $cell, ($styles[$i] ?? $styles[0])[0]), $cells, array_keys($cells));
    }

    private function row(array $cells, array $styles): TableRow
    {
        return new TableRow(array_map(fn (int $i) => $this->cell($cells[$i] ?? null, $this->widths[$i], $styles[$i]), array_keys($this->widths)));
    }

    /** عنوان المرحلة يمتد على كل الأعمدة عدا الأخير، وفيه قيمتها. */
    private function band(array $cells, array $styles): TableRow
    {
        if ($this->columns === 1 || count($cells) < 2) {
            return new TableRow([$this->cell($cells[0] ?? null, $this->layout->width, $styles[0])], true);
        }

        $last = $this->widths[$this->columns - 1];

        return new TableRow([
            $this->cell($cells[0], $this->layout->width - $last, $styles[0]),
            $this->cell($cells[1], $last, $styles[0]),
        ], true);
    }

    /** @param array{TextStyle, ?string} $style */
    private function cell(?ShapedText $text, float $width, array $style): array
    {
        return [
            'width' => $width,
            'lines' => $text?->lines($width - 2 * TableRow::PADDING_X) ?? [],
            'style' => $style[0],
            'fill' => $style[1],
        ];
    }

    /**
     * @param  list<list<ShapedText>>  $rows
     * @param  list<?float>  $given
     * @return list<float>
     */
    private function columnWidths(array $rows, array $given): array
    {
        $shortest = $natural = [];
        $padding = 2 * TableRow::PADDING_X + TableRow::BORDER;

        for ($i = 0; $i < $this->columns; $i++) {
            $cells = array_filter(array_map(fn (array $row) => $row[$i] ?? null, $rows));
            $fixed = ($given[$i] ?? 0) > 0 ? (float) $given[$i] : null;
            $shortest[$i] = $fixed ?? $padding + min(self::LONG_WORD, max(0, ...array_map(fn (ShapedText $cell) => $cell->longestWord(), $cells)));
            $natural[$i] = $fixed ?? $padding + max(0, ...array_map(fn (ShapedText $cell) => $cell->naturalWidth(), $cells));
        }

        return self::distribute($shortest, $natural, array_map(fn (int $i) => ($given[$i] ?? 0) > 0, array_keys($natural)), $this->layout->width);
    }

    /**
     * @param  list<float>  $shortest
     * @param  list<float>  $natural
     * @param  list<bool>  $fixed
     * @return list<float>
     */
    private static function distribute(array $shortest, array $natural, array $fixed, float $width): array
    {
        $wanted = array_sum($natural);
        $least = array_sum($shortest);

        if ($least >= $width) {
            return array_map(fn (float $part) => $part * $width / $least, $shortest);
        }

        if ($wanted > $width) {
            $shortest = self::keepNarrow($shortest, $natural, $width);
            $least = array_sum($shortest);
            $share = ($width - $least) / ($wanted - $least);

            return array_map(fn (float $low, float $high) => $low + ($high - $low) * $share, $shortest, $natural);
        }

        // الفائض للأعمدة التي لم يُحدد عرضها، وإن حُددت كلها فلها جميعًا.
        $flexible = array_sum(array_filter($natural, fn (int $i) => ! $fixed[$i], ARRAY_FILTER_USE_KEY)) ?: null;
        $extra = $width - $wanted;

        return array_map(fn (float $part, bool $isFixed) => match (true) {
            $flexible === null => $part + $extra * $part / $wanted,
            $isFixed => $part,
            default => $part + $extra * $part / $flexible,
        }, $natural, $fixed);
    }

    /**
     * عمود محتواه أقصر من نصيبه المتساوي يأخذ حاجته كاملة، ولا يُقطع نصه القصير لصالح عمود الوصف.
     *
     * @return list<float> أقل عرض لكل عمود.
     */
    private static function keepNarrow(array $shortest, array $natural, float $width): array
    {
        $order = array_keys($natural);
        usort($order, fn (int $a, int $b) => $natural[$a] <=> $natural[$b]);

        foreach ($order as $rank => $i) {
            $others = array_sum($shortest) - $shortest[$i];
            $rest = $width - array_sum(array_intersect_key($shortest, array_flip(array_slice($order, 0, $rank))));

            if ($natural[$i] > $rest / (count($order) - $rank) || $others + $natural[$i] > $width) {
                break;
            }

            $shortest[$i] = $natural[$i];
        }

        return $shortest;
    }
}
