<?php

namespace App\Support\Pdf\Blocks;

use App\Support\Pdf\Canvas;
use App\Support\Pdf\Column;
use App\Support\Pdf\Layout;
use App\Support\Pdf\Line;
use App\Support\Pdf\Picture;
use App\Support\Pdf\Resources;
use App\Support\Pdf\ShapedText;
use App\Support\Pdf\TextStyle;
use App\Support\Pdf\Theme;

/** بطاقة طرف: اسم الجهة، ثم بيانات الموقّع، ثم خانة للتوقيع وخانة للختم. بطاقة الفرد اسمه وتاريخ توقيعه وتوقيعه، بلا صفة ولا ختم. */
class SignatureCard
{
    /** الفراغ فوق الخانات وتحتها. */
    private const SIGNING_TOP = 5;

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

    /** خانة لم تُعبأ في بطاقة الفرد. */
    private const DOTS = '....................';

    /** ارتفاع كل خانة. الخانتان تحت بعضهما بعرض البطاقة كله: التوقيع أولًا ثم الختم. */
    private const BOX_HEIGHT = 30;

    /** خط التوقيع والختم: واضح على الورق. */
    private const LINE = 0.4;

    private const LINE_COLOR = '#7d6bb5';

    private const BOX_GAP = 9;

    /** الفراغ بين حد الخانة وما يُرسم فيها. */
    private const BOX_MARGIN = 1.6;

    private ShapedText $party;

    /** @var list<Line> */
    private array $entity;

    /** @var list<Line> الشكل القانوني للجهة في سطر ثانٍ بخط أصغر، أو لا شيء */
    private array $form = [];

    /** @var list<array{list<Line>, list<Line>}> */
    private array $rows;

    /** @var array{signature: ShapedText, seal: ShapedText} */
    private array $captions;

    private ?array $strokes;

    /** @var array{image: callable, ratio: float}|null توقيع رُفعت صورته بدل رسمه */
    private ?array $ink;

    private string $inkName;

    /** @var array{image: callable, ratio: float}|null */
    private ?array $seal;

    private string $sealName;

    private bool $isIndividual;

    /** @param array<string, string> $labels */
    public function __construct(array $labels, array $party, Layout $layout)
    {
        $type = $layout->type;
        $width = $layout->width - 2 * self::PADDING;
        $label = Theme::body()->colored(Theme::MUTED);

        $this->isIndividual = $party['individual'] ?? false;
        $blank = $this->isIndividual ? self::DOTS : $labels['blank'];
        $this->party = $type->text($party['party'], self::partyStyle());
        $this->entity = $type->text(filled($party['entity'] ?? null) ? $party['entity'] : $blank, self::entityStyle())->balanced($width);
        filled($party['form'] ?? null) && $this->form = $type->text($party['form'], self::formStyle())->lines($width);
        $this->captions = array_map(fn (string $key) => $type->text($labels[$key], self::captionStyle()), ['signature' => 'signature', 'seal' => 'seal']);
        $this->strokes = $party['strokes'] ?? null;
        $this->ink = isset($this->strokes['image'])
            ? ['image' => Picture::image(base64_decode($this->strokes['image'])), 'ratio' => $this->strokes['w'] / $this->strokes['h']] : null;
        $this->inkName = 'signature '.$party['party'];
        $this->seal = $party['seal'] ?? null;
        $this->sealName = 'seal '.$party['party'];

        foreach ($this->isIndividual ? ['name', 'date'] : ['name', 'title', 'date'] as $key) {
            $value = filled($party[$key] ?? null) ? $party[$key] : ($key === 'date' ? $labels['auto'] : $blank);
            $this->rows[] = [
                $type->text($labels[$key], $label)->lines(self::LABEL_WIDTH),
                $type->text($value, Theme::body()->weighing(700))->lines($width - self::LABEL_WIDTH),
            ];
        }
    }

    public function headerHeight(): float
    {
        return self::BORDER + self::TOP_BAR + array_sum(self::HEADER_PADDING) + self::partyStyle()->lineHeight()
            + count($this->entity) * self::entityStyle()->lineHeight() + count($this->form) * self::formStyle()->lineHeight();
    }

    public function detailsHeight(): float
    {
        return self::DETAILS_TOP + array_sum(array_map(self::rowHeight(...), $this->rows));
    }

    /** مساحة الخانات مع الفراغ فوقها وتحتها: خانة للفرد، وخانتان للجهة. */
    public function signingHeight(): float
    {
        $boxes = $this->isIndividual ? 1 : 2;

        return self::SIGNING_TOP + $boxes * self::BOX_HEIGHT + ($boxes - 1) * self::BOX_GAP + self::PADDING;
    }

    /** @param array{float, float, float} $heights ارتفاع الترويسة والبيانات والتوقيع، موحد بين البطاقتين. */
    public function draw(Canvas $canvas, Column $column, float $top, array $heights): void
    {
        [$header, $details, $signing] = $heights;
        $box = [$column->left + self::BORDER / 2, $top + self::BORDER / 2, $column->width - self::BORDER, $header + $details + $signing - self::BORDER];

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
        $y += self::partyStyle()->lineHeight();
        $inner->write($canvas, $this->entity, self::entityStyle(), $y);
        $inner->write($canvas, $this->form, self::formStyle(), $y + count($this->entity) * self::entityStyle()->lineHeight());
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
        $signature = $this->drawBox($canvas, $inner, $top + self::SIGNING_TOP, 'signature');

        if ($this->ink !== null) {
            $canvas->image($this->inkName, $this->ink['image'], self::fitted($signature, $this->ink['ratio']));
        } elseif ($this->strokes !== null) {
            $this->drawStrokes($canvas, $signature);
        }

        if ($this->isIndividual) {
            return;
        }

        $seal = $this->drawBox($canvas, $inner, $top + self::SIGNING_TOP + self::BOX_HEIGHT + self::BOX_GAP, 'seal');

        if ($this->seal !== null) {
            $canvas->image($this->sealName, $this->seal['image'], self::fitted($seal, $this->seal['ratio']));
        }
    }

    /**
     * خانة حرة بلا إطار: اسمها في أولها، وخط خفيف في أسفلها يدل على موضع التوقيع أو الختم.
     *
     * @return array{float, float, float, float} المساحة المتاحة فيها
     */
    private function drawBox(Canvas $canvas, Column $column, float $top, string $key): array
    {
        $style = self::captionStyle();
        $column->write($canvas, $this->captions[$key]->lines($column->width), $style, $top);
        $canvas->fill([$column->left, $top + self::BOX_HEIGHT - self::LINE, $column->width, self::LINE], self::LINE_COLOR);
        $margin = self::BOX_MARGIN;
        $start = $style->lineHeight() + $margin;

        return [$column->left + $margin, $top + $start, $column->width - 2 * $margin, self::BOX_HEIGHT - $start - $margin];
    }

    /** أكبر مقاس يسع الخانة بنسبة الصورة نفسها، في وسطها. */
    private static function fitted(array $box, float $ratio): array
    {
        $width = min($box[2], $box[3] * $ratio);
        $height = $width / $ratio;

        return [$box[0] + ($box[2] - $width) / 2, $box[1] + ($box[3] - $height) / 2, $width, $height];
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

    private static function formStyle(): TextStyle
    {
        return new TextStyle(500, 8.8, 1.5, Theme::MUTED);
    }

    private static function captionStyle(): TextStyle
    {
        return new TextStyle(700, 8.8, 1.6, Theme::VIOLET);
    }
}
