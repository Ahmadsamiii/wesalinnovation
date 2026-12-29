<?php

namespace App\Support\Contracts;

use App\Models\Project;

/** يحوّل الصيغة وقيمها وخطة المشروع إلى نص العقد. */
class DocumentBuilder
{
    /**
     * @param  array<string, mixed>  $template
     * @param  array<string, array{value: ?string, source: ?string}>  $values
     * @return array<string, mixed>
     */
    public static function build(Project $project, array $template, array $values): array
    {
        return self::write($project, $template, fn (string $text): string => Values::fill($text, $values));
    }

    /**
     * النصوص التي فيها خانات من بيانات الجهة، قبل تعبئتها وبأرقامها في العقد. ومفاتيح الملخص أرقام صفوفه.
     *
     * @param  array<string, mixed>  $template
     * @return array{units: array<string, string>, summary: array<int, string>}
     */
    public static function slots(Project $project, array $template): array
    {
        $document = self::write($project, $template, fn (string $text): string => $text);
        $ofParty = fn (string $text): bool => PartyData::keys($text) !== [];

        return [
            'units' => array_filter(Document::units($document), $ofParty),
            'summary' => array_filter(array_column($document['summary'], 1), $ofParty),
        ];
    }

    /**
     * @param  array<string, mixed>  $template
     * @param  callable(string): string  $fill
     * @return array<string, mixed>
     */
    private static function write(Project $project, array $template, callable $fill): array
    {
        $annexes = new Annexes($project, $template['locale']);

        return [
            'locale' => $template['locale'], 'kind' => $template['kind'], 'name' => $template['name'],
            'project' => $fill('{{project}}'), 'number' => null, 'date' => null,
            'summary' => array_map(fn (array $row): array => [$row[0], $fill($row[1])], $template['summary']),
            'agreed' => $template['agreed'],
            'parts' => array_map(fn (array $part): array => self::part($part, $annexes, $fill), $template['parts']),
        ];
    }

    /**
     * @param  array<string, mixed>  $part
     * @param  callable(string): string  $fill
     * @return array<string, mixed>
     */
    private static function part(array $part, Annexes $annexes, callable $fill): array
    {
        $blocks = [];

        foreach ($part['blocks'] as $block) {
            array_push($blocks, ...($block['type'] === 'slot' ? $annexes->slot($block['slot']) : [self::block($block, $fill)]));
        }

        foreach ($blocks as $index => $block) {
            $blocks[$index] = ['key' => 'b'.($index + 1)] + $block;
        }

        return Document::renumber(['title' => $fill($part['title']), 'blocks' => $blocks] + $part);
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  callable(string): string  $fill
     * @return array<string, mixed>
     */
    private static function block(array $block, callable $fill): array
    {
        unset($block['key']);

        return $block['type'] === 'table'
            ? array_replace($block, ['rows' => array_map(fn (array $row): array => array_map($fill, $row), $block['rows'])])
            : array_replace($block, ['text' => $fill($block['text'])]);
    }
}
