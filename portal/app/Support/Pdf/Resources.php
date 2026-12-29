<?php

namespace App\Support\Pdf;

/** ما تشترك فيه صفحات الملف: التدرجات والصور والشفافية. يُكتب كل منها مرة واحدة. */
class Resources
{
    /** حالة الرسم التي تضرب اللون فيما تحته. */
    public const MULTIPLY = 'M';

    /** رقم كائن القاموس، ويُحجز أولًا لأن ما يُرسم خارج الصفحات يشير إليه قبل اكتماله. */
    public readonly int $id;

    /** @var array<string, int> */
    private array $shadings = [];

    /** @var array<string, int> */
    private array $images = [];

    /** @var array<string, float> */
    private array $opacities = [];

    public function __construct(private PdfFile $file)
    {
        $this->id = $file->reserve();
    }

    /**
     * @param  array{float, float, float, float}  $line  بداية التدرج ونهايته.
     * @param  array<string, float>  $stops  اللون وموضعه من 0 إلى 1.
     */
    public function gradient(array $line, array $stops): string
    {
        $line = implode(' ', array_map(self::number(...), $line));
        $key = $line.json_encode($stops);

        if (! isset($this->shadings[$key])) {
            $this->shadings[$key] = $this->file->add(sprintf(
                '<</ShadingType 2 /ColorSpace /DeviceRGB /Coords [%s] /Extend [true true] /Function %s>>', $line, self::blend($stops),
            ));
        }

        return 'S'.$this->shadings[$key];
    }

    public function image(string $key, callable $embed): string
    {
        $this->images[$key] ??= $embed($this->file);

        return 'I'.$this->images[$key];
    }

    public function opacity(float $value): string
    {
        $name = 'O'.round($value * 100);
        $this->opacities[$name] = $value;

        return $name;
    }

    /** @param array<int, int> $fonts رقم كائن كل وزن. */
    public function write(array $fonts): void
    {
        $entries = ['Font' => '', 'Shading' => '', 'XObject' => '', 'ExtGState' => '/'.self::MULTIPLY.' <</BM /Multiply>> '];

        foreach ($fonts as $weight => $id) {
            $entries['Font'] .= "/F{$weight} {$id} 0 R ";
        }

        foreach ($this->shadings as $id) {
            $entries['Shading'] .= "/S{$id} {$id} 0 R ";
        }

        foreach ($this->images as $id) {
            $entries['XObject'] .= "/I{$id} {$id} 0 R ";
        }

        foreach ($this->opacities as $name => $value) {
            $entries['ExtGState'] .= "/{$name} <</ca ".self::number($value).' /CA '.self::number($value).'>> ';
        }

        $this->file->set($this->id, '<<'.implode(' ', array_map(
            fn (string $key, string $body) => "/{$key} <<{$body}>>", array_keys($entries), $entries,
        )).'>>');
    }

    public static function number(float $value): string
    {
        return rtrim(rtrim(sprintf('%.3F', $value), '0'), '.');
    }

    /** مكوّنات اللون من 0 إلى 1 كما يكتبها PDF. */
    public static function color(string $hex): string
    {
        return implode(' ', array_map(fn (string $part) => self::number(hexdec($part) / 255), str_split(ltrim($hex, '#'), 2)));
    }

    private static function blend(array $stops): string
    {
        $colors = array_keys($stops);
        $parts = [];

        for ($i = 1; $i < count($colors); $i++) {
            $parts[] = sprintf('<</FunctionType 2 /Domain [0 1] /N 1 /C0 [%s] /C1 [%s]>>', self::color($colors[$i - 1]), self::color($colors[$i]));
        }

        $bounds = implode(' ', array_map(self::number(...), array_slice(array_values($stops), 1, -1)));

        return sprintf('<</FunctionType 3 /Domain [0 1] /Functions [%s] /Bounds [%s] /Encode [%s]>>',
            implode(' ', $parts), $bounds, implode(' ', array_fill(0, count($parts), '0 1')));
    }
}
