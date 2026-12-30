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
            'interlaced' => [self::png([1, 1, 8, 2], "\0rgb", 1)],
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
     */
    public static function png(array $header, string $rows, int $interlace = 0): string
    {
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNC5', ...[...$header, 0, 0, $interlace]))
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
