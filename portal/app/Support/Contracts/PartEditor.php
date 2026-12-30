<?php

namespace App\Support\Contracts;

use App\Support\Pdf\Typesetter;

/** تعديل جزء من نص العقد أو من الصيغة: العنوان والبنود وخلايا الجداول المفتوحة. */
class PartEditor
{
    /** رموز خفية تعكس اتجاه النص، فيُقرأ على الشاشة غير ما هو في العقد. */
    private const TURNS = '/[\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u';

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function apply(array $document, array $data): array
    {
        $index = array_search($data['part'] ?? null, array_column($document['parts'], 'key'), true);

        if ($index === false) {
            throw new ContractRefused('part');
        }

        $part = $document['parts'][$index];
        $part['title'] = self::text($data['title'] ?? null) ?? $part['title'];
        $part['blocks'] = array_map(fn (array $block): array => self::block($block, $data), $part['blocks']);

        if ($part['kind'] === 'article') {
            $part['blocks'] = self::clauses($part, $data);
        }

        $document['parts'][$index] = Document::renumber($part);

        return $document;
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function block(array $block, array $data): array
    {
        // الصيغة تحوي خانات لجداول المشروع، ولا تُعدَّل.
        $key = $block['key'] ?? null;

        if ($key === null || ($block['type'] === 'table' && $block['locked'])) {
            return $block;
        }

        if ($block['type'] !== 'table') {
            $block['text'] = self::replace($data['blocks'] ?? [], $key, $block['text']);

            return $block;
        }

        foreach ($block['rows'] as $r => $cells) {
            foreach ($cells as $c => $cell) {
                $block['rows'][$r][$c] = self::replace($data['cells'][$key][$r] ?? [], $c, $cell);
            }
        }

        return $block;
    }

    /**
     * إضافة بند في آخر المادة أو حذفه. المادة لا تبقى بلا بنود، ورقم البند المحذوف لا يُعاد استعماله.
     *
     * @param  array<string, mixed>  $part
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private static function clauses(array $part, array $data): array
    {
        $last = max(array_map(fn (array $block): int => (int) substr($block['key'], 1), $part['blocks']));
        $removed = array_filter((array) ($data['remove'] ?? []), 'is_string');
        $kept = array_values(array_filter($part['blocks'], fn (array $block): bool => ! in_array($block['key'], $removed, true)));
        $added = self::text($data['add'] ?? null);

        if ($added !== null) {
            $kept[] = ['key' => 'b'.($last + 1), 'type' => $part['number'] === null ? 'text' : 'clause', 'number' => null, 'text' => $added];
        }

        return $kept === [] ? throw new ContractRefused('empty_article') : $kept;
    }

    /**
     * النص الفارغ لا يمحو بندًا ولا يُتجاهل بصمت: للحذف زره.
     *
     * @param  array<int|string, mixed>  $written
     */
    private static function replace(array $written, int|string $key, string $text): string
    {
        $new = self::text($written[$key] ?? null);

        // خانة لم تُكتب قيمتها بعد تظهر فارغة، وتبقى فراغًا في العقد.
        if ($new === null && Blanks::isWhole($text)) {
            return $text;
        }

        if ($new === null) {
            return $text !== '' && array_key_exists($key, $written) ? throw new ContractRefused('empty_clause') : $text;
        }

        return Blanks::keep($text, $new);
    }

    /** بلا رموز تحكم ولا علامات اتجاه خفية. */
    public static function plain(string $value): string
    {
        return trim((string) preg_replace(['/\r\n?/', '/[\x00-\x09\x0B-\x1F\x7F]+/u', self::TURNS, '/\n{3,}/'], ["\n", ' ', '', "\n\n"], $value));
    }

    /** النص كما يُحفظ في العقد: بلا رموز تحكم، وضمن الحد، ولا حرف لا يستطيع ملف PDF رسمه. */
    public static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $clean = Blanks::restore(self::plain($value));

        if ($clean === '') {
            return null;
        }

        if (mb_strlen($clean) > Drafts::MAX_TEXT) {
            throw new ContractRefused('too_long', ['max' => Drafts::MAX_TEXT]);
        }

        $unknown = Typesetter::unsupported($clean);

        return $unknown === [] ? $clean : throw new ContractRefused('characters', ['characters' => implode(' ', array_slice($unknown, 0, 10))]);
    }
}
