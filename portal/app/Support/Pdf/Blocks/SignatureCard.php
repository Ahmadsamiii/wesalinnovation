<?php

namespace App\Support\Pdf\Blocks;

use App\Support\Pdf\Canvas;
use App\Support\Pdf\Column;
use App\Support\Pdf\Layout;
use App\Support\Pdf\Line;
use App\Support\Pdf\Resources;
use App\Support\Pdf\ShapedText;
use App\Support\Pdf\TextStyle;
use App\Support\Pdf\Theme;

/** بطاقة طرف: اسم الجهة، ثم بيانات الموقّع، ثم توقيعه وختمه. */
class SignatureCard
{
    /** مساحة التوقيع: خط التوقيع على بعد 33 مم، ثم «التوقيع والختم». */
    public const SIGNING_HEIGHT = 46.92;

    private const RADIUS = 3;

    private const BORDER = 0.3;

    private const BORDER_COLOR = '#cbbfe9';

    private const ROW_RULE_COLOR = '#ebe5f7';

    private const TOP_BAR = 1.2;

    private const PADDING = 5;

    private const HEADER_PADDING = [4, 3.4];

    private const DETAILS_TOP = 2;

    private const ROW_PADDING = 1.7;

    private const LABEL_WIDTH = 24;

    private const SEAL = 31;

    private const LINE_OFFSET = 36;

    private const DRAWING_HEIGHT = 22;

    private const EMPTY = '........................';

    private ShapedText $party;

    /** @var list<Line> */
    private array $entity;

    /** @var list<array{list<Line>, list<Line>}> */
    private array $rows;

    private ShapedText $caption;

    private ?array $strokes;

    private mixed $seal;

    /** @param array<string, string> $labels */
    public function __construct(array $labels, array $party, Layout $layout)
    {
        $type = $layout->type;
        $width = $layout->width - 2 * self::PADDING;
        $label = Theme::body()->colored(Theme::MUTED);

        $this->party = $type->text($party['party'], self::partyStyle());
        $this->entity = $type->text($party['entity'] ?? self::EMPTY, self::entityStyle())->balanced($width);
        $this->caption = $type->text($labels['caption'], self::captionStyle());
        $this->strokes = $party['strokes'] ?? null;
        $this->seal = $party['seal'] ?? null;

        foreach (['name', 'title', 'date'] as $key) {
            $value = filled($party[$key] ?? null) ? $party[$key] : self::EMPTY;
            $this->rows[] = [
                $type->text($labels[$key], $label)->lines(self::LABEL_WIDTH),
                $type->text($value, Theme::body()->weighing(700))->lines($width - self::LABEL_WIDTH),
            ];
        }
    }

    public function headerHeight(): float
    {
        return self::BORDER + self::TOP_BAR + array_sum(self::HEADER_PADDING) + self::partyStyle()->lineHeight()
            + count($this->entity) * self::entityStyle()->lineHeight();
    }

    public function detailsHeight(): float
    {
        return self::DETAILS_TOP + array_sum(array_map(self::rowHeight(...), $this->rows));
    }

    /** @param array{float, float} $heights ارتفاع الترويسة والبيانات، موحد بين البطاقتين. */
    public function draw(Canvas $canvas, Column $column, float $top, array $heights): void
    {
        [$header, $details] = $heights;
        $box = [$column->left + self::BORDER / 2, $top + self::BORDER / 2, $column->width - self::BORDER, $header + $details + self::SIGNING_HEIGHT - self::BORDER];

        $canvas->isolated(function (Canvas $canvas) use ($box, $header) {
            $canvas->clipRounded($box, self::RADIUS);
            $canvas->fill($box, Theme::PAPER);
            $canvas->fill([$box[0], $box[1], $box[2], $header], Theme::TINT);
            $canvas->fill([$box[0], $box[1], $box[2], self::TOP_BAR + self::BORDER / 2], Theme::VIOLET);
            $canvas->fill([$box[0], $box[1] + $header, $box[2], 0.25], Theme::RULE);
        });
        $canvas->strokeRounded($box, self::RADIUS, self::BORDER_COLOR, self::BORDER);

        $inner = $column->inner(self::PADDING, $column->width - 2 * self::PADDING);
        $y = $top + self::BORDER + self::TOP_BAR + self::HEADER_PADDING[0];
        $inner->write($canvas, $this->party->lines($inner->width), self::partyStyle(), $y);
        $inner->write($canvas, $this->entity, self::entityStyle(), $y + self::partyStyle()->lineHeight());
        $this->drawDetails($canvas, $inner, $top + $header + self::DETAILS_TOP);
        $this->drawSigning($canvas, $inner, $top + $header + $details);
    }

    private function drawDetails(Canvas $canvas, Column $inner, float $y): void
    {
        foreach ($this->rows as $row) {
            [$label, $value] = $row;
            $inner->write($canvas, $label, Theme::body(), $y + self::ROW_PADDING);
            $inner->inner(self::LABEL_WIDTH)->write($canvas, $value, Theme::body(), $y + self::ROW_PADDING);
            $y += self::rowHeight($row);
            $canvas->fill([$inner->left, $y - 0.2, $inner->width, 0.2], self::ROW_RULE_COLOR);
        }
    }

    private function drawSigning(Canvas $canvas, Column $inner, float $top): void
    {
        $canvas->fill([$inner->left, $top + self::LINE_OFFSET - 0.35, $inner->width, 0.35], Theme::INK);
        $inner->writeCentered($canvas, $this->caption->lines($inner->width), self::captionStyle(), $top + self::LINE_OFFSET + 1.8);
        $area = $inner->width - self::SEAL - 2;

        if ($this->strokes !== null) {
            $height = self::DRAWING_HEIGHT;
            $this->drawStrokes($canvas, [$inner->x(0, $area), $top + 3 + (33 - $height) / 2, $area, $height]);
        }

        if ($this->seal !== null) {
            $canvas->image('seal', $this->seal, [$inner->x($area + 2, self::SEAL), $top + 3 + (33 - self::SEAL) / 2, self::SEAL, self::SEAL]);
        }
    }

    /** التوقيع كما رُسم، مصغرًا ليسع مكانه دون تغيير نسبته. */
    private function drawStrokes(Canvas $canvas, array $box): void
    {
        $width = max(1.0, (float) ($this->strokes['w'] ?? 420));
        $height = max(1.0, (float) ($this->strokes['h'] ?? 170));
        $scale = min($box[2] / $width, $box[3] / $height);

        $canvas->isolated(function (Canvas $canvas) use ($box, $width, $height, $scale) {
            $canvas->clip($box);
            $canvas->translate($box[0] + ($box[2] - $width * $scale) / 2, $box[1] + ($box[3] - $height * $scale) / 2);
            $canvas->scale($scale);
            $canvas->path(self::strokePath($this->strokes['lines'] ?? []), Theme::PEN, (float) ($this->strokes['width'] ?? 4));
        });
    }

    /** يمر المنحنى بمنتصف كل نقطتين، فلا تظهر زوايا بين نقاط الرسم. */
    private static function strokePath(array $lines): string
    {
        $path = [];
        $point = fn (float $x, float $y) => Resources::number($x).' '.Resources::number($y);

        foreach (array_filter($lines) as $line) {
            $points = array_map(fn (array $pair) => [(float) $pair[0], (float) $pair[1]], array_values($line));
            $last = end($points);
            $from = $points[0];
            $path[] = $point(...$from).' m';

            for ($i = 1; $i < count($points) - 1; $i++) {
                [$control, $next] = [$points[$i], $points[$i + 1]];
                $to = [($control[0] + $next[0]) / 2, ($control[1] + $next[1]) / 2];
                $path[] = implode(' ', [
                    $point($from[0] + ($control[0] - $from[0]) * 2 / 3, $from[1] + ($control[1] - $from[1]) * 2 / 3),
                    $point($to[0] + ($control[0] - $to[0]) * 2 / 3, $to[1] + ($control[1] - $to[1]) * 2 / 3),
                    $point(...$to), 'c',
                ]);
                $from = $to;
            }

            $path[] = $point(...$last).' l';
        }

        return implode("\n", $path);
    }

    private static function rowHeight(array $row): float
    {
        return max(count($row[0]), count($row[1])) * Theme::body()->lineHeight() + 2 * self::ROW_PADDING + 0.2;
    }

    private static function partyStyle(): TextStyle
    {
        return new TextStyle(700, 8.6, 1.5, Theme::VIOLET);
    }

    private static function entityStyle(): TextStyle
    {
        return new TextStyle(700, 11.4, 1.55);
    }

    private static function captionStyle(): TextStyle
    {
        return new TextStyle(500, 9, 1.8, Theme::MUTED);
    }
}
