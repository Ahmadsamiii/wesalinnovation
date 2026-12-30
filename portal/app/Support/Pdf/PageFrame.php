<?php

namespace App\Support\Pdf;

/** ما يتكرر في كل صفحة: الشريطان، والترويسة بالشعار، والتذييل، والعلامة المائية. */
class PageFrame
{
    /** حدود المحتوى من أعلى الصفحة. */
    public const TOP = 34;

    public const BOTTOM = 265;

    public const SIDE = 18;

    private const STRIP = 2.2;

    private const STRIP_COLORS = [Theme::LILAC => 0, Theme::VIOLET => 0.5, Theme::PRIMARY => 1];

    /** الشعار: من أعلى الصفحة، ثم عرضه وارتفاعه. */
    private const LOGO = [10, 44, 14.52];

    private const RULE = 0.25;

    private const FOOTER_TOP = 278.07;

    private const FOOTER_TEXT = 281.32;

    private const ICON = 3.44;

    private const ICON_GAP = 1.6;

    private const WATERMARK_ANGLE = -32;

    /** أعرض ما تصل إليه العلامة المائية قبل أن تُصغَّر. */
    private const WATERMARK_WIDTH = 215;

    private Column $column;

    private TextStyle $watermarkStyle;

    /** @var list<Line> */
    private array $meta;

    private ?Line $watermark = null;

    /** @param array{number: ?string, date: ?string, watermark: ?string} $details */
    public function __construct(private Resources $resources, private Typesetter $type, private string $locale, array $details)
    {
        $this->column = new Column(self::SIDE, Canvas::WIDTH - 2 * self::SIDE, $locale === 'ar');
        $this->watermarkStyle = new TextStyle(900, 150, 1, Theme::WATERMARK);
        $this->meta = array_map(
            fn (string $key) => $type->spans([[$this->label($key).': ', 700], [preg_replace('/\s+/u', ' ', $details[$key] ?? $this->label('auto')), 400]], self::metaStyle())->lines(PHP_INT_MAX)[0],
            ['number', 'date'],
        );

        if (filled($details['watermark'] ?? null)) {
            $this->watermark = $type->line($details['watermark'], $this->watermarkStyle);
        }
    }

    public function column(): Column
    {
        return $this->column;
    }

    public function open(): Canvas
    {
        $canvas = new Canvas($this->resources);
        $canvas->fill([0, 0, Canvas::WIDTH, Canvas::HEIGHT], Theme::PAPER);
        $canvas->gradient([0, 0, Canvas::WIDTH, self::STRIP], 90, self::STRIP_COLORS);
        $canvas->gradient([0, Canvas::HEIGHT - self::STRIP, Canvas::WIDTH, self::STRIP], 90, self::STRIP_COLORS);

        [$top, $width, $height] = self::LOGO;
        $canvas->image('logo', Picture::logo(...), [$this->column->x(0, $width), $top, $width, $height]);
        $style = self::metaStyle();
        $end = $this->column->rtl ? $this->column->left : $this->column->left + $this->column->width;

        foreach ($this->meta as $i => $line) {
            $y = $top + $height / 2 - $style->lineHeight() + $i * $style->lineHeight() + $style->baseline();
            $canvas->text($line, $this->column->rtl ? $end : $end - $line->width, $y);
        }

        $canvas->fill([$this->column->left, $top + $height + 4, $this->column->width, self::RULE], Theme::RULE);

        return $canvas;
    }

    /** يُرسم التذييل بعد اكتمال التوزيع، لأن عدد الصفحات لا يُعرف قبله. */
    public function close(Canvas $canvas, int $page, int $pages): void
    {
        $canvas->fill([$this->column->left, self::FOOTER_TOP, $this->column->width, self::RULE], Theme::RULE);
        $address = config("company.{$this->locale}.address");
        $this->contact($canvas, 'pin', $address, [0, true]);
        $this->contact($canvas, 'registry', $this->label('registration').' '.config('company.registration'), [1, true]);
        $this->contact($canvas, 'phone', config('company.phone'), [0, false]);
        $this->contact($canvas, 'mail', config('company.email'), [1, false]);

        $style = self::footerStyle()->weighing(700);
        $text = $this->label('page', ['page' => $page, 'pages' => $pages]);
        $this->column->writeCentered($canvas, $this->type->text($text, $style)->lines(60), $style, self::FOOTER_TEXT + $style->lineHeight());
        $this->drawWatermark($canvas);
    }

    /** @param array{int, bool} $place السطر، وهل هو عند بداية القراءة أم نهايتها. */
    private function contact(Canvas $canvas, string $icon, string $text, array $place): void
    {
        [$row, $atStart] = $place;
        $style = self::footerStyle();
        $line = $this->type->line($text, $style);
        $top = self::FOOTER_TEXT + $row * $style->lineHeight();
        $edge = $atStart ? 0 : $this->column->width - self::ICON;
        $offset = $atStart ? self::ICON + self::ICON_GAP : $this->column->width - self::ICON - self::ICON_GAP - $line->width;

        $canvas->icon($icon, $this->column->x($edge, self::ICON), $top + ($style->lineHeight() - self::ICON) / 2, self::ICON);
        $canvas->text($line, $this->column->x($offset, $line->width), $top + $style->baseline());
    }

    /** تُرسم آخرًا وتُضرب ألوانها فيما تحتها، فتظهر فوق البطاقات والجداول ويبقى النص بلونه. */
    private function drawWatermark(Canvas $canvas): void
    {
        if ($this->watermark === null) {
            return;
        }

        $scale = min(1, self::WATERMARK_WIDTH / $this->watermark->width);

        // لا يدخل نصها في البحث والنسخ.
        $canvas->decoration(fn (Canvas $canvas) => $canvas->multiplied('watermark', function (Canvas $canvas) use ($scale) {
            $canvas->translate(Canvas::WIDTH / 2, Canvas::HEIGHT / 2);
            $canvas->rotate(self::WATERMARK_ANGLE);
            $canvas->scale($scale);
            $canvas->text($this->watermark, -$this->watermark->width / 2, $this->watermarkStyle->baseline() - $this->watermarkStyle->lineHeight() / 2);
        }));
    }

    private function label(string $key, array $values = []): string
    {
        return trans('contract_pdf.'.$key, $values, $this->locale);
    }

    private static function metaStyle(): TextStyle
    {
        return new TextStyle(400, 8.6, 1.7);
    }

    private static function footerStyle(): TextStyle
    {
        return new TextStyle(400, 8.2, 1.5);
    }
}
