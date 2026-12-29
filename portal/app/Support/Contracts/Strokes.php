<?php

namespace App\Support\Contracts;

/** رسم التوقيع كما أرسله المتصفح: نقاط داخل اللوحة، وحد لعددها، ولا يُقبل رسم شبه فارغ. */
class Strokes
{
    private const MAX_LINES = 60;

    private const MAX_POINTS = 4000;

    private const MAX_BYTES = 120_000;

    /** أقل طول للرسم مقابل عرض اللوحة، وأقل عدد من النقاط. */
    private const MIN_LENGTH = 0.25;

    private const MIN_POINTS = 8;

    /**
     * @return array{w: int, h: int, width: float, lines: list<list<array{float, float}>>}|null
     */
    public static function read(mixed $json): ?array
    {
        $data = is_string($json) && strlen($json) <= self::MAX_BYTES ? json_decode($json, true, 8) : null;

        if (! is_array($data) || ! self::sized($data) || ! is_array($data['lines'] ?? null) || count($data['lines']) > self::MAX_LINES) {
            return null;
        }

        $lines = [];

        foreach ($data['lines'] as $line) {
            $points = self::points($line, $data['w'], $data['h']);

            if ($points === null) {
                return null;
            }

            $lines[] = $points;
        }

        $strokes = ['w' => $data['w'], 'h' => $data['h'], 'width' => round((float) $data['width'], 1), 'lines' => $lines];

        return self::isDrawn($strokes) ? $strokes : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function sized(array $data): bool
    {
        foreach (['w' => [100, 2000], 'h' => [50, 1000]] as $side => [$min, $max]) {
            if (! is_int($data[$side] ?? null) || $data[$side] < $min || $data[$side] > $max) {
                return false;
            }
        }

        return is_numeric($data['width'] ?? null) && $data['width'] >= 1 && $data['width'] <= 12;
    }

    /**
     * @return list<array{float, float}>|null
     */
    private static function points(mixed $line, int $width, int $height): ?array
    {
        if (! is_array($line) || $line === [] || count($line) > self::MAX_POINTS) {
            return null;
        }

        $points = [];

        foreach ($line as $point) {
            [$x, $y] = [$point[0] ?? null, $point[1] ?? null];

            if ((! is_int($x) && ! is_float($x)) || (! is_int($y) && ! is_float($y))) {
                return null;
            }

            $points[] = [round(min(max($x, 0), $width), 1), round(min(max($y, 0), $height), 1)];
        }

        return $points;
    }

    /**
     * @param  array{w: int, lines: list<list<array{float, float}>>}  $strokes
     */
    private static function isDrawn(array $strokes): bool
    {
        $count = $length = 0;

        foreach ($strokes['lines'] as $line) {
            $count += count($line);

            for ($i = 1; $i < count($line); $i++) {
                $length += hypot($line[$i][0] - $line[$i - 1][0], $line[$i][1] - $line[$i - 1][1]);
            }
        }

        return $count >= self::MIN_POINTS && $count <= self::MAX_POINTS && $length >= $strokes['w'] * self::MIN_LENGTH;
    }
}
