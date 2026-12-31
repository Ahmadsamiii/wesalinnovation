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

        if (($data['drop'] ?? false) && $part['kind'] === 'article' && $part['number'] !== null) {
            return self::dropArticle($document, $index);
        }

        $part['title'] = self::text($data['title'] ?? null) ?? $part['title'];
        $part['blocks'] = array_map(fn (array $block): array => self::block($block, $data), $part['blocks']);

        if ($part['kind'] === 'article') {
            $part['blocks'] = self::clauses($part, $data);
        } elseif ($part['kind'] === 'annex') {
            $part['blocks'] = self::annexClauses($part, $data);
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

    /** هل في الجزء قائمة بنود مفتوحة، مثل «خارج نطاق العمل» في الملحق 1. */
    public static function hasOpenList(array $part): bool
    {
        return in_array(true, array_column($part['blocks'], 'open'), true);
    }

    /**
     * في الملحق يُحذف أي بند. والإضافة تكون في القائمة المفتوحة وحدها، بعد آخر بند فيها. ولا تبقى القائمة المفتوحة بلا بند.
     *
     * @param  array<string, mixed>  $part
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private static function annexClauses(array $part, array $data): array
    {
        $blocks = $part['blocks'];
        $last = max([0, ...array_map(fn (array $block): int => (int) substr($block['key'] ?? 'b0', 1), $blocks)]);
        $removed = array_filter((array) ($data['remove'] ?? []), 'is_string');
        $gone = fn (array $block): bool => $block['type'] === 'clause' && in_array($block['key'] ?? null, $removed, true);
        $kept = array_values(array_filter($blocks, fn (array $block): bool => ! $gone($block)));
        $added = self::hasOpenList($part) ? self::text($data['add'] ?? null) : null;

        if ($added !== null) {
            $new = ['key' => 'b'.($last + 1), 'type' => 'clause', 'number' => null, 'open' => true, 'text' => $added];
            array_splice($kept, self::afterOpenList($blocks, $kept, $gone), 0, [$new]);
        }

        return ! self::hasOpenList($part) || in_array(true, array_column($kept, 'open'), true) ? $kept : throw new ContractRefused('empty_list');
    }

    /**
     * موضع البند الجديد: بعد آخر بند مفتوح باقٍ، وإن حُذفت كلها فمكان أولها.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<array<string, mixed>>  $kept
     */
    private static function afterOpenList(array $blocks, array $kept, callable $gone): int
    {
        $left = array_keys(array_filter($kept, fn (array $block): bool => $block['open'] ?? false));

        if ($left !== []) {
            return end($left) + 1;
        }

        $first = array_key_first(array_filter($blocks, fn (array $block): bool => $block['open'] ?? false));

        return count(array_filter(array_slice($blocks, 0, (int) $first), fn (array $block): bool => ! $gone($block)));
    }

    /**
     * حذف مادة كاملة. المواد التي بعدها تُرقَّم من جديد وبنودها معها. ولا يخلو العقد من المواد.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private static function dropArticle(array $document, int $index): array
    {
        $parts = $document['parts'];
        unset($parts[$index]);
        $number = 0;

        foreach ($parts as $at => $part) {
            if ($part['kind'] === 'article' && $part['number'] !== null) {
                $parts[$at] = Document::renumber(['number' => ++$number] + $part);
            }
        }

        $document['parts'] = array_values($parts);

        return $number === 0 ? throw new ContractRefused('last_article') : $document;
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
