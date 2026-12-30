<?php

namespace Tests\Unit\Pdf;

use App\Support\Pdf\PdfFile;
use App\Support\Pdf\Picture;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PictureTest extends TestCase
{
    private const RGBA = 6;

    public function test_transparency_becomes_a_separate_mask(): void
    {
        // صفان، والثاني مرشَّح بالفرق عن سابقه: تبقى قيم الترشيح كما هي في القناتين.
        $image = self::png([2, 2, 8, self::RGBA], "\x01".'abcd'.'efgh'."\x02".'ijkl'.'mnop');
        $output = $this->embed($image);

        $this->assertStringContainsString("\x01abcefg\x02ijkmno", $output['text']);
        $this->assertStringContainsString("\x01dh\x02lp", $output['text']);
        $this->assertStringContainsString('/SMask 1 0 R', $output['raw']);
    }

    public function test_an_opaque_picture_is_kept_as_it_is(): void
    {
        $output = $this->embed(self::png([1, 1, 8, 2], "\0rgb"));

        $this->assertStringContainsString("\0rgb", $output['text']);
        $this->assertStringNotContainsString('SMask', $output['raw']);
    }

    public function test_the_ratio_keeps_the_shape_of_the_picture(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'seal');
        file_put_contents($path, self::png([4, 2, 8, 0], str_repeat("\0abcd", 2)));
        $this->assertSame(2.0, Picture::ratio($path));
        unlink($path);
    }

    public function test_the_opacity_is_read_back_from_every_filter(): void
    {
        // خمسة أسطر، كل سطر بترشيح مختلف، وقناة الشفافية وحدها غير صفرية.
        $row = fn (int $filter, int ...$values): string => chr($filter).implode('', array_map(fn (int $value): string => "\0\0\0".chr($value), $values));
        $rows = $row(0, 10, 20, 30).$row(1, 10, 10, 10).$row(2, 1, 1, 1).$row(3, 5, 5, 5).$row(4, 1, 1, 1);
        $opacity = Picture::planes(self::png([3, 5, 8, self::RGBA], $rows))[3];

        $this->assertSame([[10, 20, 30], [10, 20, 30], [11, 21, 31], [10, 20, 30], [11, 21, 31]], array_map(
            fn (string $line): array => array_map(ord(...), str_split($line)), str_split($opacity, 3),
        ));
    }

    public function test_a_picture_without_transparency_has_no_opacity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Picture::planes(self::png([1, 1, 8, 2], "\0rgb"));
    }

    #[DataProvider('unusable')]
    public function test_an_unusable_file_is_refused(string $data): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->embed($data);
    }

    /** @return array<string, array{string}> */
    public static function unusable(): array
    {
        return [
            'empty' => [''],
            'not png' => ['GIF89a'],
            'interlaced' => [self::png([1, 1, 8, 2], "\0rgb", [0, 0, 1])],
            'unknown compression' => [self::png([1, 1, 8, 2], "\0rgb", [1, 0, 0])],
            'unknown filter method' => [self::png([1, 1, 8, 2], "\0rgb", [0, 7, 0])],
            'too large' => [self::png([5000, 5000, 8, 2], "\0rgb")],
            'no palette' => [self::png([1, 1, 8, 3], "\0a")],
            'odd depth' => [self::png([1, 1, 4, self::RGBA], "\0ab")],
            'opaque and cut short' => [self::png([2, 2, 8, 2], "\0rgb")],
            'far more data than its size' => [self::png([1, 1, 8, 2], str_repeat("\0", 100000))],
            'cut short' => [self::png([2, 2, 8, self::RGBA], "\0abcd")],
        ];
    }

    /**
     * @param  array{int, int, int, int}  $header  العرض والارتفاع والعمق والنوع.
     * @param  array{int, int, int}  $methods  الضغط والترشيح والتداخل.
     */
    public static function png(array $header, string $rows, array $methods = [0, 0, 0]): string
    {
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNC5', ...[...$header, ...$methods]))
            .$chunk('IDAT', gzcompress($rows)).$chunk('IEND', '');
    }

    /** @return array{raw: string, text: string} */
    private function embed(string $data): array
    {
        $path = tempnam(sys_get_temp_dir(), 'seal');
        file_put_contents($path, $data);

        try {
            $file = new PdfFile;
            Picture::png($path)($file);
            $raw = $file->output(1, 1);
        } finally {
            unlink($path);
        }

        return ['raw' => $raw, 'text' => PdfReader::streams($raw)];
    }
}
