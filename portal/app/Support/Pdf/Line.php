<?php

namespace App\Support\Pdf;

/** سطر جاهز للرسم: مقاطع مرتبة من اليسار، وعرضه بالمليمتر. */
readonly class Line
{
    /** @param list<array{font: Font, style: TextStyle, color: string, x: float, glyphs: list<array{int, int, int, ?int}>}> $pieces */
    public function __construct(public array $pieces, public float $width) {}
}
