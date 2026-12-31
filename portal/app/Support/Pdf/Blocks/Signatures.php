<?php

namespace App\Support\Pdf\Blocks;

use App\Support\Pdf\Canvas;
use App\Support\Pdf\Column;
use App\Support\Pdf\Layout;

/** بطاقتا الطرفين جنبًا إلى جنب، بارتفاع واحد لكل جزء منهما. */
class Signatures extends Block
{
    private const GAP = 7;

    private const MARGIN_TOP = 4;

    /** @var list<SignatureCard> */
    private array $cards;

    private float $headerHeight;

    private float $detailsHeight;

    private float $signingHeight;

    /**
     * @param  array<string, string>  $labels
     * @param  list<array{party: string, entity: ?string, name: ?string, title: ?string, date: ?string, strokes: ?array, seal: array{image: callable, ratio: float}|null, individual?: bool}>  $parties
     */
    public function __construct(array $labels, array $parties, Layout $layout)
    {
        $width = self::cardWidth($layout->width);
        $this->cards = array_map(fn (array $party) => new SignatureCard($labels, $party, new Layout($layout->type, $width)), $parties);
        $this->headerHeight = max(array_map(fn (SignatureCard $card) => $card->headerHeight(), $this->cards));
        $this->detailsHeight = max(array_map(fn (SignatureCard $card) => $card->detailsHeight(), $this->cards));
        $this->signingHeight = max(array_map(fn (SignatureCard $card) => $card->signingHeight(), $this->cards));
    }

    public function height(): float
    {
        return $this->headerHeight + $this->detailsHeight + $this->signingHeight;
    }

    public function marginTop(): float
    {
        return self::MARGIN_TOP;
    }

    public function draw(Canvas $canvas, Column $column, float $top): void
    {
        $width = self::cardWidth($column->width);

        foreach ($this->cards as $i => $card) {
            $card->draw($canvas, $column->inner($i * ($width + self::GAP), $width), $top, [$this->headerHeight, $this->detailsHeight, $this->signingHeight]);
        }
    }

    private static function cardWidth(float $width): float
    {
        return ($width - self::GAP) / 2;
    }
}
