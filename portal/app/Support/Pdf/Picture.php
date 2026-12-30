<?php

namespace App\Support\Pdf;

use InvalidArgumentException;

/**
 * صورة تُضمَّن في الملف دون امتداد gd. ملف PDF يفهم ترشيح PNG، فلا تُفك إلا الصور ذات
 * الشفافية، ولفصل قناتها وحدها: ترشيح PNG يعمل على كل قناة مستقلة، فتُفصل البايتات كما هي.
 */
class Picture
{
    private const SIGNATURE = "\x89PNG\r\n\x1a\n";

    /** الألوان في البكسل، والشفافية منها، لكل نوع في ترويسة PNG. */
    private const CHANNELS = [0 => [1, false], 2 => [3, false], 3 => [1, false], 4 => [1, true], 6 => [3, true]];

    /** عمق اللون المسموح لكل نوع. */
    private const DEPTHS = [0 => [1, 2, 4, 8, 16], 2 => [8, 16], 3 => [1, 2, 4, 8], 4 => [8, 16], 6 => [8, 16]];

    /** حد يكفي ختمًا بدقة الطباعة، ويمنع صورة تستهلك ذاكرة الخادم. */
    private const MAX_PIXELS = 2_000_000;

    /** الشعار المجهز في tools/pdf-fonts.py. */
    public static function logo(PdfFile $file): int
    {
        $data = file_get_contents(resource_path('pdf/logo.bin'));
        $parts = [];

        while ($data !== '') {
            $length = unpack('N', $data)[1];
            $parts[] = substr($data, 4, $length);
            $data = substr($data, 4 + $length);
        }

        [, $width, $height] = unpack('N2', $parts[0]);
        $mask = $file->rawStream(self::entries($width, $height, '/DeviceGray').' /Filter /FlateDecode', $parts[2]);

        return $file->rawStream(self::entries($width, $height, '/DeviceRGB')." /Filter /FlateDecode /SMask {$mask} 0 R", $parts[1]);
    }

    /** @return callable(PdfFile): int */
    public static function png(string $path): callable
    {
        return self::image(self::load($path));
    }

    /**
     * صورة PNG من بياناتها، لا من ملف.
     *
     * @return callable(PdfFile): int
     */
    public static function image(string $data): callable
    {
        $chunks = self::chunks($data);
        $header = self::header($chunks);
        [$colors, $alpha] = self::CHANNELS[$header['type']];
        // الفك والفصل هنا لا عند التضمين، فتظهر الصورة التالفة قبل بدء الرسم.
        $rows = self::rows($chunks['IDAT'], $header);
        $layers = $alpha ? self::separate($rows, $colors, $header) : null;

        return fn (PdfFile $file) => self::embed($file, $chunks, $header, $layers);
    }

    /** نسبة العرض إلى الارتفاع، فتُرسم الصورة بشكلها. */
    public static function ratio(string $path): float
    {
        [$width, $height] = self::size(self::load($path));

        return $width / $height;
    }

    /** @return array{int, int} العرض والارتفاع. */
    public static function size(string $data): array
    {
        $header = self::header(self::chunks($data));

        return [$header['width'], $header['height']];
    }

    /**
     * القنوات الأربع بعد رفع ترشيحها، وآخرها الشفافية: بايت لكل بكسل. تلزمها صورة ملونة ذات شفافية بعمق 8.
     *
     * @return list<string>
     */
    public static function planes(string $data): array
    {
        $chunks = self::chunks($data);
        $header = self::header($chunks);

        if ($header['type'] !== 6 || $header['depth'] !== 8) {
            throw new InvalidArgumentException('صورة PNG بلا قناة شفافية.');
        }

        $rows = self::rows($chunks['IDAT'], $header);

        return array_map(fn (int $channel): string => self::plane($rows, $channel, $header['width']), [0, 1, 2, 3]);
    }

    /** الصورة نفسها بلا ما أُلحق بها: لا نص ولا موقع ولا بايت بعد نهايتها. */
    public static function bare(string $data): string
    {
        $chunks = self::chunks($data);
        $rows = self::rows($chunks['IDAT'], self::header($chunks));
        $parts = ['IHDR' => $chunks['IHDR'], 'IDAT' => gzcompress($rows), 'IEND' => ''];

        return self::SIGNATURE.implode('', array_map(
            fn (string $type, string $part): string => pack('N', strlen($part)).$type.$part.pack('N', crc32($type.$part)), array_keys($parts), $parts,
        ));
    }

    private static function load(string $path): string
    {
        return is_file($path) ? file_get_contents($path) : '';
    }

    /** قناة واحدة من صورة رباعية القنوات: ترشيح PNG يعمل على كل قناة مستقلة. */
    private static function plane(string $rows, int $channel, int $width): string
    {
        $pick = '/.{'.$channel.'}(.).{'.(3 - $channel).'}/s';
        $above = str_repeat("\0", $width);
        $plain = '';

        foreach (str_split($rows, $width * 4 + 1) as $row) {
            $plain .= $above = self::unfiltered($row[0].preg_replace($pick, '$1', substr($row, 1)), $above);
        }

        return $plain;
    }

    /** سطر من قناة واحدة كما كان قبل ترشيح PNG. أوله بايت نوع الترشيح. */
    private static function unfiltered(string $row, string $above): string
    {
        $filter = ord($row[0]);
        $left = $corner = 0;
        $plain = '';

        for ($x = 0; $x < strlen($above); $x++) {
            $up = ord($above[$x]);
            $left = (ord($row[$x + 1]) + match ($filter) {
                0 => 0,
                1 => $left,
                2 => $up,
                3 => intdiv($left + $up, 2),
                4 => self::paeth($left, $up, $corner),
                default => throw new InvalidArgumentException('صورة PNG بترشيح غير معروف.'),
            }) & 255;
            $corner = $up;
            $plain .= chr($left);
        }

        return $plain;
    }

    /** أقرب الجيران الثلاثة إلى مجموعهم، كما يعرّفه معيار PNG. */
    private static function paeth(int $left, int $up, int $corner): int
    {
        [$a, $b, $c] = [abs($up - $corner), abs($left - $corner), abs($left + $up - 2 * $corner)];

        return $a <= $b && $a <= $c ? $left : ($b <= $c ? $up : $corner);
    }

    /**
     * @param  array<string, string>  $chunks
     * @return array<string, int>
     */
    private static function header(array $chunks): array
    {
        $header = unpack('Nwidth/Nheight/Cdepth/Ctype/Ccompression/Cfilter/Cinterlace', $chunks['IHDR']);
        $pixels = $header['width'] * $header['height'];
        $painted = $header['type'] !== 3 || strlen($chunks['PLTE'] ?? '') >= 3;

        if (! in_array($header['depth'], self::DEPTHS[$header['type']] ?? [], true) || $header['compression'] + $header['filter'] + $header['interlace'] !== 0
            || $pixels === 0 || $pixels > self::MAX_PIXELS || ! $painted) {
            throw new InvalidArgumentException('صورة PNG بنوع غير مدعوم أو أكبر من الحد.');
        }

        return $header;
    }

    /** بيانات الصورة بعد فكها، بحد أعلى لا يتجاوز ما تحتاجه أبعادها. */
    private static function rows(string $data, array $header): string
    {
        [$colors, $alpha] = self::CHANNELS[$header['type']];
        $size = (intdiv($header['width'] * ($colors + (int) $alpha) * $header['depth'] + 7, 8) + 1) * $header['height'];
        $rows = @gzuncompress($data, $size + 1024);

        if ($rows === false || strlen($rows) < $size) {
            throw new InvalidArgumentException('صورة PNG ناقصة.');
        }

        return substr($rows, 0, $size);
    }

    /** @return array<string, string> */
    private static function chunks(string $data): array
    {
        if (! str_starts_with($data, self::SIGNATURE)) {
            throw new InvalidArgumentException('الملف ليس صورة PNG.');
        }

        $chunks = ['IDAT' => '', 'IHDR' => ''];
        $position = strlen(self::SIGNATURE);

        while ($position + 8 <= strlen($data)) {
            ['length' => $length, 'type' => $type] = unpack('Nlength/a4type', $data, $position);
            $chunks[$type] = ($chunks[$type] ?? '').substr($data, $position + 8, $length);
            $position += $length + 12;
        }

        if (strlen($chunks['IHDR']) !== 13 || $chunks['IDAT'] === '') {
            throw new InvalidArgumentException('صورة PNG ناقصة.');
        }

        return $chunks;
    }

    /** @param ?array{string, string} $layers الألوان والشفافية بعد فصلهما. */
    private static function embed(PdfFile $file, array $chunks, array $header, ?array $layers): int
    {
        [$colors] = self::CHANNELS[$header['type']];
        $entries = self::entries($header['width'], $header['height'], self::colorSpace($chunks, $header['type']), $header['depth']);

        if ($layers === null) {
            $mask = self::paletteMask($chunks, $header['type']);

            return $file->rawStream($entries.self::filtered($colors, $header).$mask, $chunks['IDAT']);
        }

        [$pixels, $opacity] = $layers;
        $mask = $file->rawStream(
            self::entries($header['width'], $header['height'], '/DeviceGray', $header['depth']).self::filtered(1, $header),
            gzcompress($opacity),
        );

        return $file->rawStream($entries.self::filtered($colors, $header)." /SMask {$mask} 0 R", gzcompress($pixels));
    }

    private static function entries(int $width, int $height, string $colors, int $depth = 8): string
    {
        return "/Type /XObject /Subtype /Image /Width {$width} /Height {$height} /ColorSpace {$colors} /BitsPerComponent {$depth}";
    }

    private static function filtered(int $colors, array $header): string
    {
        return " /Filter /FlateDecode /DecodeParms <</Predictor 15 /Colors {$colors} /BitsPerComponent {$header['depth']} /Columns {$header['width']}>>";
    }

    private static function colorSpace(array $chunks, int $type): string
    {
        return match ($type) {
            0, 4 => '/DeviceGray',
            2, 6 => '/DeviceRGB',
            3 => '[/Indexed /DeviceRGB '.(intdiv(strlen($chunks['PLTE']), 3) - 1).' <'.bin2hex($chunks['PLTE']).'>]',
        };
    }

    /** لوحة ألوان فيها لون شفاف تمامًا: يُخفى بمداه. */
    private static function paletteMask(array $chunks, int $type): string
    {
        $clear = $type === 3 ? strpos($chunks['tRNS'] ?? '', "\0") : false;

        return $clear === false ? '' : " /Mask [{$clear} {$clear}]";
    }

    /** @return array{string, string} سطور الألوان وسطور الشفافية، ولكل سطر بايت ترشيحه. */
    private static function separate(string $data, int $colors, array $header): array
    {
        $sample = intdiv($header['depth'], 8);
        $row = $header['width'] * ($colors + 1) * $sample;

        $pixel = '/(.{'.$colors * $sample.'})(.{'.$sample.'})/s';
        $pixels = $opacity = '';

        for ($y = 0; $y < $header['height']; $y++) {
            $start = $y * ($row + 1);
            $line = substr($data, $start + 1, $row);
            $pixels .= $data[$start].preg_replace($pixel, '$1', $line);
            $opacity .= $data[$start].preg_replace($pixel, '$2', $line);
        }

        return [$pixels, $opacity];
    }
}
