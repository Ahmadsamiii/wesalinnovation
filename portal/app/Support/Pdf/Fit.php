<?php

namespace App\Support\Pdf;

/**
 * سطر واحد بعرض محدد بالضبط. النص لا يتغير، ويتغير حجم الخط وحده.
 * يُستعمل حيث يجب أن تتحاذى حافتا السطر مع حافتي عنصر آخر، كالرقم والتاريخ تحت رمز QR.
 */
final class Fit
{
    private const TOLERANCE = 0.01;

    private const ROUNDS = 4;

    /** @return array{line: Line, style: TextStyle} السطر بعرض $width بالمليمتر، والشكل الذي يحمل الحجم الجديد. */
    public static function line(Typesetter $type, string $text, TextStyle $style, float $width): array
    {
        $line = $type->line($text, $style);

        for ($round = 0; $round < self::ROUNDS && $line->width > 0 && abs($line->width - $width) > self::TOLERANCE; $round++) {
            $style = new TextStyle($style->weight, $style->points * $width / $line->width, $style->leading, $style->color);
            $line = $type->line($text, $style);
        }

        return ['line' => $line, 'style' => $style];
    }
}
