<?php

namespace App\Support\Pdf;

use App\Support\Pdf\Blocks\Block;
use App\Support\Pdf\Blocks\Heading;
use App\Support\Pdf\Blocks\HeadingLevel;
use App\Support\Pdf\Blocks\Hero;
use App\Support\Pdf\Blocks\Signatures;
use App\Support\Pdf\Blocks\SubHeading;
use App\Support\Pdf\Blocks\TableBuilder;
use App\Support\Pdf\Blocks\Text;
use InvalidArgumentException;

/** يحوّل بيانات العقد إلى كتل مرتبة: رأس الوثيقة، فالبيانات، فالمواد، فالتوقيعان، فالملاحق. */
class DocumentBlocks
{
    /** عرض عمود الأسماء في جدول بيانات العقد. */
    private const SUMMARY_LABEL_WIDTH = 42;

    public function __construct(private string $locale, private Layout $layout) {}

    /** @return list<Block> */
    public function from(array $document, array $options): array
    {
        $parts = $document['parts'] ?? [];
        $annexes = array_values(array_filter($parts, fn (array $part) => $part['kind'] === 'annex'));
        $articles = array_filter($parts, fn (array $part) => $part['kind'] !== 'annex');

        return [
            new Hero(['title' => $document['name'] ?? '', 'label' => $this->label('project'), 'project' => $document['project'] ?? ''], $this->layout, $options['mark'] ?? null),
            ...$this->summary($document['summary'] ?? []),
            ...array_merge([], ...array_map(fn (array $part) => $this->part($part, HeadingLevel::Article), $articles)),
            ...$this->signatures($document['agreed'] ?? '', $options),
            ...array_merge([], ...array_map(
                fn (array $part, int $i) => $this->part($part, $i === 0 ? HeadingLevel::FirstAnnex : HeadingLevel::Annex),
                $annexes, array_keys($annexes),
            )),
        ];
    }

    /** @return list<Block> */
    private function summary(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $table = (new TableBuilder($this->layout))->build(['rows' => $rows, 'widths' => [self::SUMMARY_LABEL_WIDTH]]);

        return [new Heading($this->label('summary'), null, $this->layout), $table];
    }

    /** @return list<Block> */
    private function part(array $part, HeadingLevel $level): array
    {
        $number = $part['number'] ?? null;
        $label = $number === null ? null : $this->label($part['kind'], ['number' => $number]);

        return [
            new Heading($part['title'] ?? '', $label, $this->layout, $level),
            ...array_map($this->block(...), array_values($part['blocks'] ?? [])),
        ];
    }

    private function block(array $block): Block
    {
        $number = filled($block['number'] ?? null) ? (string) $block['number'] : null;

        return match ($block['type']) {
            'table' => (new TableBuilder($this->layout))->build($block),
            'heading' => new SubHeading($block['text'] ?? '', $number, $this->layout),
            default => new Text($block['text'] ?? '', $number, $this->layout),
        };
    }

    /** اسم الشركة بلا اختصار الشكل القانوني، فهو يُكتب كاملًا في سطر تحته. */
    private function plainEntity(string $entity): string
    {
        $abbreviation = (string) config("company.{$this->locale}.abbreviation");

        return $abbreviation === '' ? $entity : trim(str_replace($abbreviation, '', $entity));
    }

    /** @return list<Block> */
    private function signatures(string $agreed, array $options): array
    {
        $signatures = $options['signatures'] ?? [];
        $company = $signatures['company'] ?? [];
        $client = $signatures['client'] ?? [];
        $signed = isset($company['strokes'], $client['strokes']);
        $ceo = config("company.{$this->locale}.ceo");

        return array_filter([
            new Heading($this->label('signatures'), null, $this->layout),
            // العنوان والإقرار والبطاقتان في صفحة واحدة، فلا يُوقَّع في صفحة ليس فيها ما وُقّع عليه.
            $agreed === '' ? null : new Text($agreed, null, $this->layout, leadsNext: true),
            new Signatures(trans('contract_pdf.signature', [], $this->locale), [
                [...$company, 'party' => $this->label('first_party'),
                    'entity' => $this->plainEntity($company['entity'] ?? config("company.{$this->locale}.name")),
                    'form' => config("company.{$this->locale}.form"),
                    'name' => $company['name'] ?? $ceo['name'], 'title' => $company['title'] ?? $ceo['title'],
                    'seal' => $signed ? $this->seal($options['seal'] ?? null) : null],
                [...$client, 'party' => $this->label('second_party'), 'seal' => $signed ? $this->seal($options['client_seal'] ?? null) : null],
            ], $this->layout),
        ]);
    }

    /**
     * ملف ختم تالف أو ناقص لا يوقف إصدار عقد وقّعه الطرفان: يصدر دونه، ويُسجَّل السبب.
     *
     * @return array{image: callable, ratio: float}|null
     */
    private function seal(?string $path): ?array
    {
        if ($path === null) {
            return null;
        }

        try {
            return ['image' => Picture::png($path), 'ratio' => Picture::ratio($path)];
        } catch (InvalidArgumentException $error) {
            report($error);

            return null;
        }
    }

    private function label(string $key, array $values = []): string
    {
        return trans('contract_pdf.'.$key, $values, $this->locale);
    }
}
