<?php

namespace App\Support\Pdf;

use App\Support\Pdf\Blocks\Block;
use App\Support\Pdf\Blocks\Heading;

/** يوزع الكتل على الصفحات: لا يبقى عنوان وحده آخر الصفحة، وتُقسَّم الكتلة الطويلة. */
class Flow
{
    /** @var list<Canvas> */
    private array $pages = [];

    /** @var list<array{string, int, float}> عناوين الوثيقة ومواضعها، لفهرس الملف. */
    private array $outline = [];

    private float $y = 0;

    /** هامش الكتلة السابقة، ويُدمج مع هامش التي تليها كما في CSS. */
    private float $margin = 0;

    public function __construct(private PageFrame $frame, private Column $column) {}

    /**
     * @param  list<Block>  $blocks
     * @return list<Canvas>
     */
    public function lay(array $blocks): array
    {
        $this->newPage();

        foreach ($blocks as $i => $block) {
            if ($block instanceof Heading && $block->startsPage && ! $this->isBlank()) {
                $this->newPage();
            }

            $this->place($block, $this->leadingHeight($blocks, $i));
        }

        return $this->pages;
    }

    /** @return list<array{string, int, float}> */
    public function outline(): array
    {
        return $this->outline;
    }

    /** @param float $needed ما يلزم بقاؤه معًا: العنوان وأول ما بعده. */
    private function place(Block $block, float $needed): void
    {
        $gap = max($this->margin, $block->marginTop());

        if ($needed > PageFrame::BOTTOM - $this->y - $gap && ! $this->isBlank()) {
            $this->newPage();
        }

        // هامش العنوان يسقط أول الصفحة، فتبدأ الصفحات كلها من سطر واحد.
        $this->y += $this->isBlank() ? 0 : $gap;

        while ($block->height() > PageFrame::BOTTOM - $this->y) {
            $parts = $block->split(PageFrame::BOTTOM - $this->y);

            if ($parts === null) {
                break;
            }

            $this->draw($parts[0]);
            $this->newPage();
            $block = $parts[1];
        }

        $this->draw($block);
    }

    private function draw(Block $block): void
    {
        if ($block instanceof Heading) {
            $this->outline[] = [$block->title, count($this->pages) - 1, $this->y];
        }

        $block->draw($this->pages[array_key_last($this->pages)], $this->column, $this->y);
        $this->y += $block->height();
        $this->margin = $block->marginBottom();
    }

    /** @param list<Block> $blocks */
    private function leadingHeight(array $blocks, int $i): float
    {
        $block = $blocks[$i];

        if (! $block->leadsNext() || ! isset($blocks[$i + 1])) {
            return $block->leadingHeight();
        }

        return $block->height()
            + max($block->marginBottom(), $blocks[$i + 1]->marginTop())
            + $this->leadingHeight($blocks, $i + 1);
    }

    private function isBlank(): bool
    {
        return $this->y === (float) PageFrame::TOP;
    }

    private function newPage(): void
    {
        $this->pages[] = $this->frame->open();
        $this->y = PageFrame::TOP;
        $this->margin = 0;
    }
}
