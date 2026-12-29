<?php

namespace App\Support\Pdf\Blocks;

use App\Support\Pdf\Canvas;
use App\Support\Pdf\Column;
use App\Support\Pdf\Layout;
use App\Support\Pdf\TextStyle;
use App\Support\Pdf\Theme;

/** رأس الوثيقة: اسم العقد واسم المشروع على لوح متدرج. */
class Hero extends Block
{
    private const RADIUS = 3.2;

    private const PADDING = 9;

    private const PADDING_BOTTOM = 8;

    private const MARK_HEIGHT = 6.6;

    private const MARK_SPACE = 3.4;

    private const RULE_SPACE = 5;

    private const RULE = 0.25;

    private const PROJECT_SPACE = 4.4;

    private const LABEL_GAP = 4;

    private const LILAC_LIGHT = '#a98be0';

    private const LABEL_COLOR = '#cfc4ee';

    private TextStyle $titleStyle;

    private TextStyle $projectStyle;

    private TextStyle $labelStyle;

    private array $title;

    private array $project;

    private array $label;

    public function __construct(string $title, string $label, string $project, Layout $layout)
    {
        $this->titleStyle = new TextStyle(900, 25, 1.35, Theme::PAPER);
        $this->projectStyle = new TextStyle(700, 13.5, 1.5, Theme::PAPER);
        $this->labelStyle = new TextStyle(500, 9.6, 1.5, self::LABEL_COLOR);
        $inner = $layout->width - 2 * self::PADDING;

        $this->title = $layout->type->text($title, $this->titleStyle)->balanced($inner);
        $this->label = $layout->type->text($label, $this->labelStyle)->lines($inner);
        $this->project = $layout->type->text($project, $this->projectStyle)->lines($inner - $this->label[0]->width - self::LABEL_GAP);
    }

    public function height(): float
    {
        return self::PADDING + self::MARK_HEIGHT + self::MARK_SPACE + count($this->title) * $this->titleStyle->lineHeight()
            + self::RULE_SPACE + self::RULE + self::PROJECT_SPACE + count($this->project) * $this->projectStyle->lineHeight()
            + self::PADDING_BOTTOM;
    }

    public function marginBottom(): float
    {
        return 5;
    }

    public function draw(Canvas $canvas, Column $column, float $top): void
    {
        $area = [$column->left, $top, $column->width, $this->height()];

        $canvas->isolated(function (Canvas $canvas) use ($area) {
            $canvas->clipRounded($area, self::RADIUS);
            $canvas->gradient($area, 115, [Theme::INK => 0, Theme::PRIMARY => 0.58, Theme::VIOLET => 1]);
        });

        $inner = $column->inner(self::PADDING, $column->width - 2 * self::PADDING);
        $this->drawMark($canvas, $inner, $top + self::PADDING);

        $y = $top + self::PADDING + self::MARK_HEIGHT + self::MARK_SPACE;
        $inner->write($canvas, $this->title, $this->titleStyle, $y);
        $y += count($this->title) * $this->titleStyle->lineHeight() + self::RULE_SPACE;

        $canvas->isolated(function (Canvas $canvas) use ($inner, $y) {
            $canvas->opacity(0.28);
            $canvas->fill([$inner->left, $y, $inner->width, self::RULE], Theme::PAPER);
        });

        $this->drawProject($canvas, $inner, $y + self::RULE + self::PROJECT_SPACE);
    }

    private function drawMark(Canvas $canvas, Column $inner, float $top): void
    {
        $canvas->slanted([$inner->x(0, 1.3), $top, 1.3, self::MARK_HEIGHT],
            fn (Canvas $canvas, array $area) => $canvas->fill($area, self::LILAC_LIGHT));
        $canvas->slanted([$inner->x(3.9, 13), $top, 13, self::MARK_HEIGHT], function (Canvas $canvas, array $area) {
            $canvas->clipRounded($area, 0.7);
            $canvas->fill($area, Theme::PAPER);
        });
    }

    /** الوسم أصغر من الاسم، ويقف معه على خط كتابة واحد. */
    private function drawProject(Canvas $canvas, Column $inner, float $top): void
    {
        $label = $this->label[0];
        $canvas->text($label, $inner->x(0, $label->width), $top + $this->projectStyle->baseline());
        $inner->inner($label->width + self::LABEL_GAP)->write($canvas, $this->project, $this->projectStyle, $top);
    }
}
