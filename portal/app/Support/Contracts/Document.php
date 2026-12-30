<?php

namespace App\Support\Contracts;

use App\Support\Pdf\Typesetter;

/**
 * نص العقد: أجزاء فيها بنود وجداول. لكل نص رقم ثابت مثل «a9.b2» أو «x1.b1.r3.c2»،
 * ومواضع الملاحظات فيه بعدد الأحرف.
 */
class Document
{
    /** خانة لم تُعبأ. لا يُرسل عقد وفيه خانة فارغة عدا تاريخه، فهو تاريخ آخر توقيع. */
    public const BLANK = '................................';

    /** الخانة في النص. والنقطة التي بعد نقاطها الاثنتين والثلاثين نقطة آخر الجملة، لا جزء منها. */
    public const DOTS = '/\.{32}(?=\.(?!\.))|\.{8,}/';

    private const DATE_UNIT = 'parties.b1';

    private const UNIT = '/^(parties|[ax]\d{1,3})(?:\.(b\d{1,4})(?:\.r(\d{1,4})\.c(\d{1,2}))?)?$/D';

    /**
     * موضع النص داخل الوثيقة، أو لا شيء إن لم يوجد.
     *
     * @param  array<string, mixed>  $document
     * @return list<int|string>|null
     */
    private static function path(array $document, string $unit): ?array
    {
        if (preg_match(self::UNIT, $unit, $found) !== 1) {
            return null;
        }

        $part = array_search($found[1], array_column($document['parts'], 'key'), true);

        if ($part === false || ! isset($found[2])) {
            return $part === false ? null : ['parts', $part, 'title'];
        }

        $block = array_search($found[2], array_column($document['parts'][$part]['blocks'], 'key'), true);

        if ($block === false) {
            return null;
        }

        $cell = isset($found[3]) ? ['rows', (int) $found[3], (int) $found[4]] : ['text'];

        return ['parts', $part, 'blocks', $block, ...$cell];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public static function unit(array $document, string $unit): ?string
    {
        $path = self::path($document, $unit);
        $text = $path === null ? null : data_get($document, implode('.', $path));

        return is_string($text) ? $text : null;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    public static function write(array $document, string $unit, string $text): array
    {
        $path = self::path($document, $unit);

        if ($path !== null) {
            data_set($document, implode('.', $path), $text);
        }

        return $document;
    }

    /**
     * كل النصوص بأرقامها، بترتيب ظهورها.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, string>
     */
    public static function units(array $document): array
    {
        $units = [];

        foreach ($document['parts'] as $part) {
            $units[$part['key']] = $part['title'];

            foreach ($part['blocks'] as $block) {
                $id = $part['key'].'.'.$block['key'];

                if ($block['type'] !== 'table') {
                    $units[$id] = $block['text'];

                    continue;
                }

                foreach ($block['rows'] as $r => $cells) {
                    foreach ($cells as $c => $cell) {
                        $units["$id.r$r.c$c"] = $cell;
                    }
                }
            }
        }

        return $units;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>|null
     */
    public static function part(array $document, string $key): ?array
    {
        return collect($document['parts'])->firstWhere('key', $key);
    }

    /**
     * أجزاء فيها خانات لم تُعبأ.
     *
     * @param  array<string, mixed>  $document
     * @return list<string>
     */
    public static function blanks(array $document): array
    {
        return [
            ...(self::isHeadBlank($document) ? [__('contracts.server.place.data')] : []),
            ...self::partsWhere($document, fn (string $text, string $unit): bool => $unit !== self::DATE_UNIT && self::isBlank($text)),
        ];
    }

    /**
     * في اسم المشروع أو جدول البيانات خانة ناقصة. لا يُعدَّلان مع المواد، فتُكتب قيمتها وتُنشأ المسودة من جديد.
     *
     * @param  array<string, mixed>  $document
     */
    public static function isHeadBlank(array $document): bool
    {
        return self::isBlank(implode("\n", [$document['project'], ...array_column($document['summary'], 1)]));
    }

    /**
     * أجزاء فيها حرف عربي في عقد بالإنجليزية.
     *
     * @param  array<string, mixed>  $document
     * @return list<string>
     */
    public static function foreign(array $document): array
    {
        return $document['locale'] !== 'en' ? []
            : self::partsWhere($document, fn (string $text): bool => preg_match('/\p{Arabic}/u', $text) === 1);
    }

    /**
     * أجزاء فيها رموز لا يستطيع ملف العقد رسمها. و«بيانات العقد» اسمه ومشروعه وملخصه ورؤوس جداوله.
     *
     * @param  array<string, mixed>  $document
     * @return list<string>
     */
    public static function undrawable(array $document): array
    {
        $around = [$document['name'], $document['project'], $document['agreed'], $document['summary'], data_get($document, 'parts.*.blocks.*.head')];
        $text = '';
        array_walk_recursive($around, function (mixed $value) use (&$text): void {
            $text .= is_string($value) ? $value : '';
        });

        return [
            ...(Typesetter::unsupported($text) === [] ? [] : [__('contracts.server.place.data')]),
            ...self::partsWhere($document, fn (string $text): bool => Typesetter::unsupported($text) !== []),
        ];
    }

    /**
     * في سطر التاريخ خانة واحدة، يُعبأ مكانها تاريخ العقد عند آخر توقيع.
     *
     * @param  array<string, mixed>  $document
     */
    public static function datable(array $document): bool
    {
        return self::isDateLine(self::DATE_UNIT, (string) self::unit($document, self::DATE_UNIT));
    }

    /** السطر الذي يعبئ النظام تاريخه، وفيه خانة واحدة. */
    public static function isDateLine(string $unit, string $text): bool
    {
        return $unit === self::DATE_UNIT && preg_match_all(self::DOTS, $text) === 1;
    }

    /**
     * بصمة جزء كما فُتح للتعديل، ليُعرف إن غيّره أحد بعد ذلك.
     *
     * @param  array<string, mixed>  $part
     */
    public static function fingerprint(array $part): string
    {
        return substr(self::hash($part), 0, 32);
    }

    public static function isBlank(string $text): bool
    {
        return preg_match('/\.{8,}|\{\{/', $text) === 1;
    }

    /**
     * النسخة التي يحملها الملف الموقّع: يُعبأ تاريخ العقد بتاريخ آخر توقيع.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    public static function dated(array $document, string $number, string $date): array
    {
        $intro = (string) self::unit($document, self::DATE_UNIT);
        $document = self::write($document, self::DATE_UNIT, preg_replace(self::DOTS, $date, $intro, 1));

        return array_replace($document, ['number' => $number, 'date' => $date]);
    }

    /**
     * بصمة النص الذي وقّع عليه الطرفان.
     *
     * @param  array<string, mixed>  $document
     */
    public static function hash(array $document): string
    {
        return hash('sha256', json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /**
     * أرقام بنود المادة «9.1»، وأرقام بنود الملحق تبدأ من 1 بعد كل عنوان.
     *
     * @param  array<string, mixed>  $part
     * @return array<string, mixed>
     */
    public static function renumber(array $part): array
    {
        $count = 0;

        foreach ($part['blocks'] as $index => $block) {
            if ($block['type'] === 'heading') {
                $count = 0;
            }

            if ($block['type'] === 'clause') {
                $count++;
                $part['blocks'][$index]['number'] = $part['kind'] === 'article' ? $part['number'].'.'.$count : (string) $count;
            }
        }

        return $part;
    }

    /**
     * اسم الجزء في القوائم والملاحظات: «المادة 9» أو «الملحق 1» أو عنوانه.
     *
     * @param  array<string, mixed>  $part
     */
    public static function label(array $part): string
    {
        return $part['number'] === null ? __('contracts.server.place.'.($part['kind'] === 'parties' ? 'parties' : 'preamble'))
            : __('contracts.server.place.'.$part['kind'], ['number' => $part['number']]);
    }

    /**
     * مكان الملاحظة: «المادة 9، البند 9.2».
     *
     * @param  array<string, mixed>  $document
     */
    public static function place(array $document, string $unit): string
    {
        [$key, $block] = array_pad(explode('.', $unit), 2, null);
        $part = self::part($document, $key);

        if ($part === null) {
            return '';
        }

        $number = collect($part['blocks'])->firstWhere('key', $block)['number'] ?? null;

        return self::label($part).($number === null ? '' : __('contracts.server.place.clause', ['number' => $number]));
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  callable(string, string): bool  $matches
     * @return list<string>
     */
    private static function partsWhere(array $document, callable $matches): array
    {
        return self::labels($document, collect(self::units($document))->filter($matches)->keys()->all());
    }

    /**
     * أسماء الأجزاء التي فيها هذه النصوص.
     *
     * @param  array<string, mixed>  $document
     * @param  list<string>  $units
     * @return list<string>
     */
    public static function labels(array $document, array $units): array
    {
        $keys = array_unique(array_map(fn (string $unit): string => explode('.', $unit)[0], $units));

        return array_values(array_map(fn (string $key): string => self::label(self::part($document, $key)), $keys));
    }
}
