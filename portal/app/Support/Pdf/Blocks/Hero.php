<?php

namespace App\Support\Pdf\Blocks;

use App\Support\Pdf\Canvas;
use App\Support\Pdf\Column;
use App\Support\Pdf\Fit;
use App\Support\Pdf\Layout;
use App\Support\Pdf\Line;
use App\Support\Pdf\TextStyle;
use App\Support\Pdf\Theme;
use App\Support\QrCode;

/**
 * رأس الوثيقة: اسم العقد واسم المشروع على لوح متدرج. وعلى جهة نهاية القراءة رمز QR
 * يفتح صفحة التحقق، وتحته رقم الوثيقة وتاريخها، يفصله عن النص خط طولي خفيف.
 */
class Hero extends Block
{
    private const RADIUS = 3.2;

    private const PADDING = 8;

    private const MARK_HEIGHT = 4.6;

    private const MARK_GAP = 3.2;

    private const PROJECT_SPACE = 2.2;

    private const LABEL_GAP = 2;

    private const LILAC_LIGHT = '#a98be0';

    private const LABEL_COLOR = '#cfc4ee';

    private const DATE_COLOR = '#d9d0f3';

    /** الصندوق الأبيض الذي يحمل الرمز، وهوامشه، وعرض العمود الذي يحمله مع الرقم والتاريخ. */
    private const QR_BOX = 24;

    private const QR_PAD = 2.4;

    private const QR_ZONE = 30;

    private const QR_TEXT_GAP = 2.2;

    private const SEPARATOR_GAP = 7;

    private const SEPARATOR = 0.25;

    private TextStyle $titleStyle;

    private TextStyle $projectStyle;

    private TextStyle $labelStyle;

    private TextStyle $numberStyle;

    private TextStyle $dateStyle;

    private array $title;

    private array $project;

    private array $label;

    /** @var list<Line> */
    private array $number = [];

    /** @var list<Line> */
    private array $date = [];

    /** عرض النص بعد أن يترك للرمز مكانه. */
    private float $textWidth;

    /**
     * @param  array{title: string, label: string, project: string}  $text
     * @param  array{url: string, number: string, date: string}|null  $mark
     */
    public function __construct(array $text, Layout $layout, private ?array $mark = null)
    {
        ['title' => $title, 'label' => $label, 'project' => $project] = $text;
        $this->titleStyle = new TextStyle(900, 22, 1.4, Theme::PAPER);
        $this->projectStyle = new TextStyle(700, 12.5, 1.5, Theme::PAPER);
        $this->labelStyle = new TextStyle(500, 9.6, 1.5, self::LABEL_COLOR);
        $this->numberStyle = new TextStyle(700, 7.2, 1.5, Theme::PAPER);
        $this->dateStyle = new TextStyle(500, 7, 1.5, self::DATE_COLOR);
        $inner = $layout->width - 2 * self::PADDING;
        $this->textWidth = $this->mark === null ? $inner : $inner - self::QR_ZONE - 2 * self::SEPARATOR_GAP - self::SEPARATOR;

        $this->title = $layout->type->text($title, $this->titleStyle)->balanced($this->textWidth - $this->markWidth() - self::MARK_GAP);
        $this->label = $layout->type->text($label, $this->labelStyle)->lines($this->textWidth);
        $this->project = $layout->type->text($project, $this->projectStyle)->lines($this->textWidth - $this->label[0]->width - self::LABEL_GAP);

        if ($this->mark !== null) {
            // الرقم والتاريخ بعرض الرمز بالضبط: تتحاذى حافتاهما مع حافتيه، ويتغير حجم الخط ولا يتغير النص.
            ['line' => $number, 'style' => $this->numberStyle] = Fit::line($layout->type, $this->mark['number'], $this->numberStyle, self::QR_BOX);
            ['line' => $date, 'style' => $this->dateStyle] = Fit::line($layout->type, $this->mark['date'], $this->dateStyle, self::QR_BOX);
            $this->number = [$number];
            $this->date = [$date];
        }
    }

    public function height(): float
    {
        return 2 * self::PADDING + max($this->textHeight(), $this->mark === null ? 0 : $this->markHeight());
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
        $this->drawText($canvas, $inner->inner(0, $this->textWidth), $top + ($this->height() - $this->textHeight()) / 2);

        if ($this->mark !== null) {
            $this->drawMark($canvas, $inner, $top);
        }
    }

    private function textHeight(): float
    {
        return count($this->title) * $this->titleStyle->lineHeight() + self::PROJECT_SPACE + count($this->project) * $this->projectStyle->lineHeight();
    }

    private function markHeight(): float
    {
        return self::QR_BOX + self::QR_TEXT_GAP + $this->numberStyle->lineHeight() + $this->dateStyle->lineHeight();
    }

    /** عرض العنصرين المائلين: الشرطة الرفيعة ثم المستطيل. */
    private function markWidth(): float
    {
        return 1.3 + 2.6 + 9;
    }

    private function drawText(Canvas $canvas, Column $text, float $top): void
    {
        $line = $this->titleStyle->lineHeight();

        $this->drawSlants($canvas, $text, $top + ($line - self::MARK_HEIGHT) / 2);
        $text->inner($this->markWidth() + self::MARK_GAP)->write($canvas, $this->title, $this->titleStyle, $top);

        $y = $top + count($this->title) * $line + self::PROJECT_SPACE;
        $label = $this->label[0];
        $canvas->text($label, $text->x(0, $label->width), $y + $this->projectStyle->baseline());
        $text->inner($label->width + self::LABEL_GAP)->write($canvas, $this->project, $this->projectStyle, $y);
    }

    /** العنصران المائلان قبل العنوان في سطره الأول. */
    private function drawSlants(Canvas $canvas, Column $text, float $top): void
    {
        $canvas->slanted([$text->x(0, 1.3), $top, 1.3, self::MARK_HEIGHT],
            fn (Canvas $canvas, array $area) => $canvas->fill($area, self::LILAC_LIGHT));
        $canvas->slanted([$text->x(3.9, 9), $top, 9, self::MARK_HEIGHT], function (Canvas $canvas, array $area) {
            $canvas->clipRounded($area, 0.7);
            $canvas->fill($area, Theme::PAPER);
        });
    }

    /** الخط الفاصل، ثم الرمز في صندوقه الأبيض، ثم الرقم والتاريخ تحته. كله في منتصف ارتفاع اللوح. */
    private function drawMark(Canvas $canvas, Column $inner, float $top): void
    {
        $height = $this->height();
        $rule = $height / 4;

        $canvas->isolated(function (Canvas $canvas) use ($inner, $top, $height, $rule) {
            $canvas->opacity(0.28);
            $canvas->fill([$inner->x($this->textWidth + self::SEPARATOR_GAP, self::SEPARATOR), $top + ($height - $rule) / 2, self::SEPARATOR, $rule], Theme::PAPER);
        });

        $zone = $inner->inner($inner->width - self::QR_ZONE, self::QR_ZONE);
        $y = $top + ($height - $this->markHeight()) / 2;
        $box = [$zone->left + (self::QR_ZONE - self::QR_BOX) / 2, $y, self::QR_BOX, self::QR_BOX];

        $canvas->isolated(function (Canvas $canvas) use ($box) {
            $canvas->clipRounded($box, 1.6);
            $canvas->fill($box, Theme::PAPER);
        });
        $this->drawModules($canvas, $box);

        $y += self::QR_BOX + self::QR_TEXT_GAP;
        $zone->writeCentered($canvas, $this->number, $this->numberStyle, $y);
        $zone->writeCentered($canvas, $this->date, $this->dateStyle, $y + $this->numberStyle->lineHeight());
    }

    /** المربعات الداكنة صفًّا صفًّا، وكل متصل منها مستطيل واحد. */
    private function drawModules(Canvas $canvas, array $box): void
    {
        $rows = QrCode::matrix($this->mark['url']);
        $size = (self::QR_BOX - 2 * self::QR_PAD) / count($rows);

        foreach ($rows as $y => $row) {
            for ($x = 0, $count = count($row); $x < $count; $x++) {
                if (! $row[$x]) {
                    continue;
                }

                $start = $x;

                while ($x + 1 < $count && $row[$x + 1]) {
                    $x++;
                }

                $canvas->fill([$box[0] + self::QR_PAD + $start * $size, $box[1] + self::QR_PAD + $y * $size, ($x - $start + 1) * $size, $size], Theme::INK);
            }
        }
    }
}
