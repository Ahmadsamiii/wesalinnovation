<?php

namespace App\Support\Contracts;

/**
 * بيانات الجهة داخل نص عدّله من يصوغ العقد. تُعرف كل قيمة بالكلمة التي قبلها وما يليها في الصيغة،
 * فلا تُقبل زيادة ملتصقة بها، ولا يمس تحديثها رقمًا آخر يشبهها. المسافات وعلامات الترقيم لا تُقارن.
 */
class PartyText
{
    private const LETTER = '[\p{L}\p{M}\p{N}]';

    private const BREAK = '[^\p{L}\p{M}\p{N}]*';

    /** أسماء وبريد يُحدَّث ذكرها أينما وردت في البند. أما الأرقام والصفات ففي موضعها وحده. */
    private const NAMES = ['client', 'csign', 'crep', 'cmail'];

    /** «السيد/ خالد» و«Mr. Khalid» قبل اسم الشخص. */
    private const HONORIFIC = '(?:(?:السيدة?|الأستاذة?|المهندسة?|الدكتورة?|[مدأ]|Mr|Mrs|Ms|Eng|Dr)(?:\s*[.\/]+\s*|\s+))?';

    /**
     * النص يحمل كل قيمة في موضعها من الصيغة.
     *
     * @param  array<string, array<string, ?string>>  $values
     */
    public static function holds(string $source, string $text, array $values): bool
    {
        foreach (self::slots($source) as [$key, $before, $after]) {
            $value = $values[$key]['value'] ?? null;

            if ($value !== null && preg_match(self::pattern($before, $value, $after), $text) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * يضع القيم الجديدة في مواضع القديمة، ويترك ما عداها كما كتبه من يصوغ العقد.
     *
     * @param  array<string, array<string, ?string>>  $old
     * @param  array<string, array<string, ?string>>  $new
     */
    public static function swap(string $source, string $text, array $old, array $new): string
    {
        $marks = [];

        // علامة مؤقتة لكل خانة، فلا تُستبدل قيمة وُضعت للتو.
        foreach (self::slots($source) as [$key, $before, $after]) {
            $value = $old[$key]['value'] ?? null;

            if ($value !== null && ($new[$key]['value'] ?? null) !== null) {
                $marks[self::mark($key)] = $new[$key]['value'];
                $text = (string) preg_replace(self::pattern($before, $value, $after), '${1}'.self::mark($key), $text);
            }
        }

        foreach (self::names($old, $new) as $name => $key) {
            if (isset($marks[self::mark($key)])) {
                $text = (string) preg_replace('/(?<!'.self::LETTER.')'.self::words((string) $name).'(?!'.self::LETTER.')/u', self::mark($key), $text);
            }
        }

        return strtr($text, $marks);
    }

    /**
     * اسم يحمله أكثر من خانة وتغيّر في بعضها لا يُعرف المقصود به خارج موضعه، فيبقى.
     *
     * @return array<string, string>
     */
    private static function names(array $old, array $new): array
    {
        $names = [];
        $unclear = [];

        foreach (self::NAMES as $key) {
            $value = $old[$key]['value'] ?? null;

            if ($value === null) {
                continue;
            }

            if (isset($names[$value]) && ($new[$names[$value]]['value'] ?? null) !== ($new[$key]['value'] ?? null)) {
                $unclear[$value] = true;
            }

            $names[$value] ??= $key;
        }

        return array_diff_key($names, $unclear);
    }

    /**
     * خانات بيانات الجهة في الصيغة، ومع كل خانة نمط ما قبلها وما بعدها.
     *
     * @return list<array{string, string, string}>
     */
    private static function slots(string $source): array
    {
        // بين كل قطعتين من النص اسم خانة: نص، اسم، نص، اسم، نص.
        $pieces = preg_split('/\{\{(\w+)\}\}/', $source, -1, PREG_SPLIT_DELIM_CAPTURE);
        $slots = [];

        for ($i = 1; $i < count($pieces); $i += 2) {
            if (in_array($pieces[$i], PartyData::KEYS, true)) {
                $slots[] = [$pieces[$i], self::before($pieces[$i], $pieces[$i - 1]), self::after($pieces[$i], $pieces[$i + 1])];
            }
        }

        return $slots;
    }

    /** اسم الجهة قد يسبقه «السادة» وما يشبهها. وغيره تسبقه كلمة الصيغة، أو علامة ترقيم إن لم تسبقه كلمة. */
    private static function before(string $key, string $piece): string
    {
        if ($key === 'client') {
            return '(?<!'.self::LETTER.')(?<!-)';
        }

        // الشرطة لا تفصل، فليس «Vice-President» هو «President».
        $before = preg_match('/('.self::LETTER.'+)'.self::BREAK.'$/u', $piece, $found) === 1
            ? '(?<!'.self::LETTER.')'.preg_quote($found[1], '/').self::BREAK
            : '(?:^|[،,؛;:.(«"“])\s*';

        return in_array($key, ['csign', 'crep'], true) ? $before.self::HONORIFIC : $before;
    }

    /** نهاية النص، أو علامة ترقيم، أو الكلمة التي تلي الخانة في الصيغة، أو قوس بعد اسم. */
    private static function after(string $key, string $piece): string
    {
        // «و» قبل خانة أخرى تلتصق بقيمتها، فلا يُشترط بعدها فراغ.
        $next = preg_match('/^'.self::BREAK.'('.self::LETTER.'+)(.?)/us', $piece, $found) === 1
            ? '|'.self::BREAK.preg_quote($found[1], '/').($found[2] === '' ? '' : '(?!'.self::LETTER.')') : '';

        $next .= in_array($key, self::NAMES, true) ? '|\s*\(' : '';

        return '(?='.self::BREAK.'$|\s*[،,؛;.:)»"”](?:[\s)»"”]|$)'.$next.')';
    }

    private static function pattern(string $before, string $value, string $after): string
    {
        return '/('.$before.')'.self::words($value).$after.'/u';
    }

    private static function words(string $value): string
    {
        return implode('\s+', array_map(fn (string $word): string => preg_quote($word, '/'), preg_split('/\s+/u', trim($value))));
    }

    private static function mark(string $key): string
    {
        return "\u{E000}".$key."\u{E001}";
    }
}
