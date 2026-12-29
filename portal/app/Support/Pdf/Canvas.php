<?php

namespace App\Support\Pdf;

/** صفحة A4 يُرسم عليها بالمليمتر، ونقطة الصفر أعلى اليسار. */
class Canvas
{
    public const WIDTH = 210;

    public const HEIGHT = 297;

    /** بُعد نقطة التحكم عن طرف ربع الدائرة. */
    private const ARC = 0.5523;

    /** ميل الشرطة والإطار المائل في عناوين الهوية: ظل 20 درجة. */
    private const SLANT = 0.36397;

    private const POINTS = 72 / 25.4;

    private string $content = '';

    public function __construct(private Resources $resources) {}

    /** يسجّل خطوط الصفحة ومحتواها، والقياس محوَّل من المليمتر إلى النقطة. */
    public function output(): string
    {
        $scale = sprintf('%.5F', self::POINTS);

        return "{$scale} 0 0 -{$scale} 0 ".sprintf('%.3F', self::HEIGHT * self::POINTS)." cm\n".$this->content;
    }

    /** يحصر ما يرسمه $draw، فلا يبقى أثر للقص أو التحويل بعده. */
    public function isolated(callable $draw): void
    {
        $this->content .= "q\n";
        $draw($this);
        $this->content .= "Q\n";
    }

    /** زخرفة لا يقرؤها قارئ الشاشة، ولا يظهر نصها عند البحث أو النسخ. */
    public function decoration(callable $draw): void
    {
        $this->content .= "/Span <</ActualText <FEFF>>> BDC\n";
        $this->isolated($draw);
        $this->content .= "EMC\n";
    }

    /**
     * رسم يُجمَّع وحده ثم تُضرب ألوانه في ألوان ما تحته: الأبيض لا يغيّر شيئًا، والنص الغامق يبقى كما هو.
     * يُكتب مرة واحدة في الملف مهما تكررت الصفحات.
     */
    public function multiplied(string $key, callable $draw): void
    {
        $name = $this->resources->image($key, function (PdfFile $file) use ($draw) {
            $layer = new self($this->resources);
            $draw($layer);

            return $file->stream(sprintf(
                '/Type /XObject /Subtype /Form /BBox [0 0 %d %d] /Group <</S /Transparency /CS /DeviceRGB>> /Resources %d 0 R',
                self::WIDTH, self::HEIGHT, $this->resources->id,
            ), $layer->content);
        });

        $this->isolated(function () use ($name) {
            $this->content .= '/'.Resources::MULTIPLY." gs\n/{$name} Do\n";
        });
    }

    public function translate(float $x, float $y): void
    {
        $this->write('1 0 0 1', $x, $y, 'cm');
    }

    public function rotate(float $degrees): void
    {
        $angle = deg2rad($degrees);
        $this->content .= sprintf("%.5F %.5F %.5F %.5F 0 0 cm\n", cos($angle), sin($angle), -sin($angle), cos($angle));
    }

    public function scale(float $factor): void
    {
        $this->content .= sprintf("%.5F 0 0 %.5F 0 0 cm\n", $factor, $factor);
    }

    public function opacity(float $value): void
    {
        $this->content .= '/'.$this->resources->opacity($value)." gs\n";
    }

    /** @param array{float, float, float, float} $box */
    public function fill(array $box, string $color): void
    {
        $this->content .= Resources::color($color)." rg\n";
        $this->write(...[...$box, 're f']);
    }

    /** @param array{float, float, float, float} $box */
    public function stroke(array $box, string $color, float $thickness): void
    {
        $this->pen($color, $thickness);
        $this->write(...[...$box, 're S']);
    }

    /** @param array{float, float, float, float} $box */
    public function clip(array $box): void
    {
        $this->write(...[...$box, 're W n']);
    }

    /** @param array{float, float, float, float} $box */
    public function clipRounded(array $box, float $radius): void
    {
        $this->rounded($box, $radius);
        $this->content .= "W n\n";
    }

    /** @param array{float, float, float, float} $box */
    public function strokeRounded(array $box, float $radius, string $color, float $thickness): void
    {
        $this->pen($color, $thickness);
        $this->rounded($box, $radius);
        $this->content .= "S\n";
    }

    /**
     * يملأ المساحة المقصوصة بتدرج زاويته كما في CSS.
     *
     * @param  array{float, float, float, float}  $box
     * @param  array<string, float>  $stops
     */
    public function gradient(array $box, float $degrees, array $stops): void
    {
        [$x, $y, $width, $height] = $box;
        $angle = deg2rad($degrees);
        $half = (abs($width * sin($angle)) + abs($height * cos($angle))) / 2;
        [$dx, $dy] = [sin($angle) * $half, -cos($angle) * $half];
        $name = $this->resources->gradient([$width / 2 - $dx, $height / 2 - $dy, $width / 2 + $dx, $height / 2 + $dy], $stops);

        $this->isolated(function () use ($x, $y, $width, $height, $name) {
            $this->translate($x, $y);
            $this->write(0, 0, $width, $height, 're W n');
            $this->content .= "/{$name} sh\n";
        });
    }

    /** يميل ما يُرسم حول منتصف المربع، كالشرطة المائلة في الهوية. */
    public function slanted(array $box, callable $draw): void
    {
        [$x, $y, $width, $height] = $box;

        $this->isolated(function () use ($x, $y, $width, $height, $draw) {
            $this->content .= sprintf("1 0 %.5F 1 %.3F %.3F cm\n", -self::SLANT, $x + self::SLANT * $height / 2, $y);
            $draw($this, [0, 0, $width, $height]);
        });
    }

    /** أوامر مسار جاهزة تُرسم بخط مستدير الأطراف. */
    public function path(string $path, string $color, float $thickness): void
    {
        $this->pen($color, $thickness);
        $this->content .= "1 J 1 j\n{$path} S\n";
    }

    public function icon(string $name, float $x, float $y, float $size): void
    {
        $this->isolated(function () use ($name, $x, $y, $size) {
            $this->translate($x, $y);
            $this->scale($size / Icons::BOX);
            $this->path(Icons::PATHS[$name], Theme::VIOLET, Icons::STROKE);
        });
    }

    /** @param array{float, float, float, float} $box */
    public function image(string $key, callable $embed, array $box): void
    {
        [$x, $y, $width, $height] = $box;
        $name = $this->resources->image($key, $embed);

        $this->isolated(function () use ($x, $y, $width, $height, $name) {
            $this->write($width, 0, 0, -$height, $x, $y + $height, 'cm');
            $this->content .= "/{$name} Do\n";
        });
    }

    public function text(Line $line, float $x, float $baseline): void
    {
        foreach ($line->pieces as $piece) {
            $this->show($piece, $x, $baseline, self::readable($piece['glyphs']));
        }

        $marked = array_filter($line->pieces, fn (array $piece) => array_filter(array_column($piece['glyphs'], 3)) !== []);

        if ($marked !== []) {
            $this->decoration(function () use ($marked, $x, $baseline) {
                foreach ($marked as $piece) {
                    $this->show($piece, $x, $baseline, array_filter($piece['glyphs'], fn (array $glyph) => $glyph[3] !== null));
                }
            });
        }
    }

    /** نص السطر دون تشكيله المرئي: مكان كل علامة رسم فارغ يحمل نصها، فتبقى الكلمة كاملة عند النسخ والبحث. */
    private static function readable(array $glyphs): array
    {
        $pen = 0;
        $out = [];

        foreach ($glyphs as [$glyph, $x, $y, $ghost]) {
            $out[] = $ghost === null ? [$glyph, $x, $y] : [$ghost, null, 0];
        }

        // الرسم الفارغ يقف حيث يبدأ حرفه، والحرف يليه في الترتيب المرئي.
        foreach (array_reverse($out, true) as $i => $row) {
            $pen = $row[1] ?? $pen;
            $out[$i][1] = $pen;
        }

        return $out;
    }

    private function show(array $piece, float $x, float $baseline, array $glyphs): void
    {
        $size = $piece['style']->size();
        $this->content .= "BT\n".Resources::color($piece['color'])." rg\n/F{$piece['font']->weight} ".sprintf('%.4F', $size)." Tf\n";
        $this->write('1 0 0 -1', $x + $piece['x'], $baseline, 'Tm');
        $this->content .= self::placement($glyphs, $piece['font'], $size)."ET\n";
    }

    /** كل رسم في موضعه: الفرق عن العرض الطبيعي يُكتب بين الرسوم، والارتفاع يُكتب للتشكيل وحده. */
    private static function placement(array $glyphs, Font $font, float $size): string
    {
        $out = '[';
        $pen = $rise = 0;

        foreach ($glyphs as [$glyph, $x, $y]) {
            $font->use($glyph);

            if ($y !== $rise) {
                $out .= '] TJ '.Resources::number($y * $size / 1000).' Ts [';
                $rise = $y;
            }

            $out .= ($x === $pen ? '' : $pen - $x).sprintf('<%04X>', $glyph);
            $pen = $x + $font->width($glyph);
        }

        return str_replace(['><', '[] TJ '], ['', ''], $out."] TJ\n").($rise === 0 ? '' : "0 Ts\n");
    }

    private function pen(string $color, float $thickness): void
    {
        $this->content .= Resources::color($color)." RG\n";
        $this->write($thickness, 'w');
    }

    private function rounded(array $box, float $radius): void
    {
        [$x, $y, $width, $height] = $box;
        [$right, $bottom] = [$x + $width, $y + $height];
        $near = $radius * (1 - self::ARC);
        $this->write($x + $radius, $y, 'm', $right - $radius, $y, 'l');
        $this->write($right - $near, $y, $right, $y + $near, $right, $y + $radius, 'c', $right, $bottom - $radius, 'l');
        $this->write($right, $bottom - $near, $right - $near, $bottom, $right - $radius, $bottom, 'c', $x + $radius, $bottom, 'l');
        $this->write($x + $near, $bottom, $x, $bottom - $near, $x, $bottom - $radius, 'c', $x, $y + $radius, 'l');
        $this->write($x, $y + $near, $x + $near, $y, $x + $radius, $y, 'c h');
    }

    private function write(string|float ...$parts): void
    {
        $this->content .= implode(' ', array_map(fn (string|float $part) => is_string($part) ? $part : Resources::number($part), $parts))."\n";
    }
}
