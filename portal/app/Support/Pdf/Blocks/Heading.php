<?php

namespace App\Support\Pdf\Blocks;

use App\Support\Pdf\Canvas;
use App\Support\Pdf\Column;
use App\Support\Pdf\Layout;
use App\Support\Pdf\TextStyle;
use App\Support\Pdf\Theme;

/** عنوان مادة أو ملحق: شرطة مائلة، ثم إطار مائل فيه الرقم، ثم العنوان. */
class Heading extends Block
{
    /** قياسات عنوان المادة ثم عنوان الملحق: [ارتفاع الشرطة، الهامش الأعلى، الهامش الأسفل]. */
    private const ARTICLE = [6.6, 6.0, 2.4];

    private const ANNEX = [8.4, 9.0, 4.0];

    private const SLASH = 1.3;

    private const GAP = 1.9;

    private const BOX_MIN = 9;

    private const BOX_PADDING = 3.4;

    /** بُعد الإطار عن العنوان. */
    private const TITLE_GAP = 3.1;

    public readonly bool $startsPage;

    private TextStyle $titleStyle;

    private array $lines;

    private ?array $label = null;

    private TextStyle $labelStyle;

    private float $boxWidth = self::BOX_MIN;

    public function __construct(
        public readonly string $title,
        ?string $label,
        Layout $layout,
        private HeadingLevel $level = HeadingLevel::Article,
    ) {
        $annex = $level !== HeadingLevel::Article;
        $this->startsPage = $level === HeadingLevel::FirstAnnex;
        $this->titleStyle = new TextStyle(900, $annex ? 18 : 14.4, 1.4);
        $this->labelStyle = new TextStyle(900, $annex ? 12.6 : 10.6, 1, Theme::PAPER);

        if ($label !== null) {
            $this->label = $layout->type->text($label, $this->labelStyle)->lines($layout->width);
            $this->boxWidth = max(self::BOX_MIN, $this->label[0]->width + 2 * self::BOX_PADDING);
        }

        $this->lines = $layout->type->text($title, $this->titleStyle)->balanced($layout->width - $this->titleOffset());
    }

    public function height(): float
    {
        return max($this->metrics()[0], count($this->lines) * $this->titleStyle->lineHeight());
    }

    public function marginTop(): float
    {
        return $this->metrics()[1];
    }

    public function marginBottom(): float
    {
        return $this->metrics()[2];
    }

    public function leadsNext(): bool
    {
        return true;
    }

    public function draw(Canvas $canvas, Column $column, float $top): void
    {
        [$mark] = $this->metrics();
        $markTop = $top + ($this->titleStyle->lineHeight() - $mark) / 2;
        $box = [$column->x(self::SLASH + self::GAP, $this->boxWidth), $markTop, $this->boxWidth, $mark];

        $canvas->slanted([$column->x(0, self::SLASH), $markTop, self::SLASH, $mark],
            fn (Canvas $canvas, array $area) => $canvas->fill($area, Theme::LILAC));
        $canvas->slanted($box, function (Canvas $canvas, array $area) {
            $canvas->clipRounded($area, 0.7);
            $canvas->gradient($area, 100, [Theme::LILAC => 0, Theme::VIOLET => 1]);
        });

        if ($this->label !== null) {
            (new Column($box[0], $box[2], $column->rtl))
                ->writeCentered($canvas, $this->label, $this->labelStyle, $markTop + ($mark - $this->labelStyle->lineHeight()) / 2);
        }

        $column->inner($this->titleOffset())->write($canvas, $this->lines, $this->titleStyle, $top);
    }

    private function titleOffset(): float
    {
        return self::SLASH + self::GAP + $this->boxWidth + self::TITLE_GAP;
    }

    /** @return array{float, float, float} */
    private function metrics(): array
    {
        return $this->level === HeadingLevel::Article ? self::ARTICLE : self::ANNEX;
    }
}
