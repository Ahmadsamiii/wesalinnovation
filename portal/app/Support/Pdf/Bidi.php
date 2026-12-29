<?php

namespace App\Support\Pdf;

/**
 * خوارزمية الاتجاه المزدوج UAX #9 لفقرة واحدة، بلا محارف التضمين الصريحة: لا ترد في
 * نصوص العقود. تعطي مستوى لكل حرف، ثم ترتيب المقاطع في السطر كما تُرى من اليسار.
 */
class Bidi
{
    /** رقم هاتف أو حساب مفصول بمسافات: يُقرأ كتلة واحدة، وإلا انعكس ترتيب أجزائه بين نص عربي. */
    private const GROUPED_NUMBER = '/(?<![\p{L}\d])(?:\+\d{1,4}|0\d+|[A-Z]{2}\d{2})(?:[ -][\dA-Z]{2,}){2,}(?![\p{L}\d])/u';

    private const BRACKETS = ['(' => ')', '[' => ']', '{' => '}'];

    private const MIRRORED = ['(' => ')', ')' => '(', '[' => ']', ']' => '[', '{' => '}', '}' => '{',
        '<' => '>', '>' => '<', '«' => '»', '»' => '«', '‹' => '›', '›' => '‹', '≤' => '≥', '≥' => '≤'];

    /** أصناف الحروف كما في الجدول الموحد، بما يرد في حروف الخط. الأول الذي يطابق يُؤخذ. */
    private const CLASSES = [
        'EN' => '/^[0-9²³¹⁰⁴-⁹₀-₉۰-۹]$/u',
        'AN' => '/^[٠-٩٫٬]$/u',
        'WS' => '/^[\s]$/u',
        'ES' => '/^[+−-]$/u',
        'ET' => '/^[#$%¢-¥°±‰₠-⃏٪]$/u',
        'CS' => '/^[,.\/:،⁄]$/u',
        'NSM' => '/^\p{M}$/u',
        'AL' => '/^[\p{Arabic}؛؟٭\x{061C}]$/u',
        'R' => '/^[\p{Hebrew}\x{200F}]$/u',
        'L' => '/^[\p{L}\x{200E}]$/u',
    ];

    /** @var array<string, string> */
    private static array $known = [];

    /** @param list<string> $chars */
    public static function mirror(array $chars): array
    {
        return array_map(fn (string $char) => self::MIRRORED[$char] ?? $char, $chars);
    }

    public static function hasRightToLeft(string $text): bool
    {
        return preg_match('/[\p{Arabic}\p{Hebrew}]/u', $text) === 1;
    }

    /**
     * @param  list<string>  $chars
     * @return list<int> مستوى كل حرف: الفردي من اليمين إلى اليسار.
     */
    public static function levels(array $chars, bool $rtl): array
    {
        if ($chars === []) {
            return [];
        }

        $base = $rtl ? 1 : 0;
        $types = self::types($chars);
        self::resolveWeak($types, $rtl ? 'R' : 'L');
        self::resolveBrackets($types, $chars, $rtl ? 'R' : 'L');
        self::resolveNeutral($types, $rtl ? 'R' : 'L');

        return array_map(fn (string $type) => match ($type) {
            'L' => $base === 0 ? 0 : 2,
            'R' => 1,
            default => 2,
        }, $types);
    }

    /**
     * القاعدة L2: من أعلى مستوى إلى أدنى مستوى فردي، تُعكس كل سلسلة متصلة.
     *
     * @param  list<int>  $levels  مستوى كل مقطع بترتيب القراءة.
     * @return list<int> أرقام المقاطع بترتيبها من اليسار.
     */
    public static function visualOrder(array $levels): array
    {
        $order = array_keys($levels);

        for ($level = $levels === [] ? 0 : max($levels); $level > 0; $level--) {
            for ($i = 0; $i < count($order); $i++) {
                $end = $i;

                while ($end < count($order) && $levels[$order[$end]] >= $level) {
                    $end++;
                }

                if ($end > $i) {
                    array_splice($order, $i, $end - $i, array_reverse(array_slice($order, $i, $end - $i)));
                    $i = $end;
                }
            }
        }

        return $order;
    }

    /** @param list<string> $chars */
    private static function types(array $chars): array
    {
        $types = array_map(self::type(...), $chars);
        $text = implode('', $chars);

        if (preg_match_all(self::GROUPED_NUMBER, $text, $found, PREG_OFFSET_CAPTURE)) {
            foreach ($found[0] as [$match, $offset]) {
                $start = mb_strlen(substr($text, 0, $offset));

                for ($i = 0; $i < mb_strlen($match); $i++) {
                    $types[$start + $i] = 'L';
                }
            }
        }

        return $types;
    }

    private static function type(string $char): string
    {
        if (isset(self::$known[$char])) {
            return self::$known[$char];
        }

        foreach (self::CLASSES as $type => $pattern) {
            if (preg_match($pattern, $char) === 1) {
                return self::$known[$char] = $type;
            }
        }

        return self::$known[$char] = 'ON';
    }

    /** القواعد من W1 إلى W7. */
    private static function resolveWeak(array &$types, string $base): void
    {
        $previous = $strong = $base;

        foreach ($types as $i => $type) {
            $type = $type === 'NSM' ? $previous : $type;
            $previous = $type;
            $strong = in_array($type, ['L', 'R', 'AL'], true) ? $type : $strong;
            $types[$i] = $type === 'EN' && $strong === 'AL' ? 'AN' : $type;
        }

        foreach ($types as $i => $type) {
            $types[$i] = $type === 'AL' ? 'R' : $type;
        }

        self::resolveSeparators($types);
        $strong = $base;

        foreach ($types as $i => $type) {
            $strong = in_array($type, ['L', 'R'], true) ? $type : $strong;
            $types[$i] = $type === 'EN' && $strong === 'L' ? 'L' : $type;
        }
    }

    /** W4 إلى W6: فاصل بين رقمين يصير رقمًا، وعلامة العملة والنسبة تتبع رقمها. */
    private static function resolveSeparators(array &$types): void
    {
        $count = count($types);

        for ($i = 1; $i < $count - 1; $i++) {
            $same = $types[$i - 1] === $types[$i + 1] ? $types[$i - 1] : null;

            if (($same === 'EN' && in_array($types[$i], ['ES', 'CS'], true)) || ($same === 'AN' && $types[$i] === 'CS')) {
                $types[$i] = $same;
            }
        }

        for ($i = 0; $i < $count; $i++) {
            if ($types[$i] !== 'ET') {
                continue;
            }

            $end = $i;

            while ($end < $count && $types[$end] === 'ET') {
                $end++;
            }

            $number = ($types[$i - 1] ?? '') === 'EN' || ($types[$end] ?? '') === 'EN';
            array_splice($types, $i, $end - $i, array_fill(0, $end - $i, $number ? 'EN' : 'ON'));
            $i = $end;
        }

        foreach ($types as $i => $type) {
            $types[$i] = in_array($type, ['ES', 'CS'], true) ? 'ON' : $type;
        }
    }

    /** N0: القوسان يأخذان اتجاه ما بينهما، فلا ينفصل قوس عن صاحبه. */
    private static function resolveBrackets(array &$types, array $chars, string $base): void
    {
        foreach (self::pairs($types, $chars) as [$open, $close]) {
            $inside = array_map(self::direction(...), array_slice($types, $open + 1, $close - $open - 1));

            if (in_array($base, $inside, true)) {
                $types[$open] = $types[$close] = $base;
            } elseif (array_filter($inside) !== []) {
                $opposite = $base === 'R' ? 'L' : 'R';
                $types[$open] = $types[$close] = self::before($types, $open, $base) === $opposite ? $opposite : $base;
            }
        }
    }

    private static function pairs(array $types, array $chars): array
    {
        $pairs = $stack = [];

        foreach ($chars as $i => $char) {
            if ($types[$i] !== 'ON') {
                continue;
            }

            if (isset(self::BRACKETS[$char])) {
                $stack[] = [self::BRACKETS[$char], $i];
            } elseif (in_array($char, self::BRACKETS, true)) {
                for ($s = count($stack) - 1; $s >= 0; $s--) {
                    if ($stack[$s][0] === $char) {
                        $pairs[] = [$stack[$s][1], $i];
                        $stack = array_slice($stack, 0, $s);
                        break;
                    }
                }
            }
        }

        sort($pairs);

        return $pairs;
    }

    /** N1 وN2: المحايد بين اتجاهين متفقين يتبعهما، وإلا فاتجاه الفقرة. */
    private static function resolveNeutral(array &$types, string $base): void
    {
        $count = count($types);

        for ($i = 0; $i < $count; $i++) {
            if (self::direction($types[$i]) !== null) {
                continue;
            }

            $end = $i;

            while ($end < $count && self::direction($types[$end]) === null) {
                $end++;
            }

            $before = $i === 0 ? $base : self::direction($types[$i - 1]);
            $after = $end === $count ? $base : self::direction($types[$end]);
            array_splice($types, $i, $end - $i, array_fill(0, $end - $i, $before === $after ? $before : $base));
            $i = $end - 1;
        }
    }

    private static function before(array $types, int $index, string $base): string
    {
        while (--$index >= 0) {
            if (($direction = self::direction($types[$index])) !== null) {
                return $direction;
            }
        }

        return $base;
    }

    /** الأرقام تُعامل كنص من اليمين إلى اليسار عند ترتيب ما حولها. */
    private static function direction(string $type): ?string
    {
        return match ($type) {
            'L' => 'L',
            'R', 'EN', 'AN' => 'R',
            default => null,
        };
    }
}
