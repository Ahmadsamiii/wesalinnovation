<?php

namespace App\Support\Contracts;

use App\Support\Riyal;
use Illuminate\Support\HtmlString;

/**
 * الخانة التي لم تُعبأ: تُحفظ في النص نقاطًا فيمنع وجودها الإرسال، وتظهر للقارئ عبارة تقول من يعبئها.
 */
class Blanks
{
    /** حرف بلا عرض مكان كل نقطة، فتبقى مواضع الملاحظات في الصفحة كما هي في الخادم. */
    private const HIDDEN = "\u{2060}";

    /** نص كله خانة واحدة، فحقله فارغ. */
    public static function isWhole(string $text): bool
    {
        return preg_match('/^\s*\.{8,}\s*$/D', $text) === 1;
    }

    /** للقراءة وللحقول: العبارة مكان النقاط. و$unit موضع النص، ليُعرف سطر التاريخ. */
    public static function say(string $text, string $locale, string $unit = ''): string
    {
        return preg_replace(Document::DOTS, self::phrase($text, $locale, $unit), $text);
    }

    /** لصفحة العقد: العبارة من ملف الأنماط، وعدد أحرف النص لا يتغير. */
    public static function html(string $text, string $locale, string $unit = ''): HtmlString
    {
        $open = '<span class="gap '.(Document::isDateLine($unit, $text) ? 'auto-date' : 'miss').'" data-say="'.e(self::phrase($text, $locale, $unit)).'">';

        return new HtmlString(preg_replace_callback(
            Document::DOTS,
            fn (array $dots): string => $open.str_repeat(self::HIDDEN, strlen($dots[0])).'</span>',
            (string) Riyal::html($text, $locale),
        ));
    }

    /**
     * عبارة الخانة في الحقل تُحفظ خانة، ولو حُذف قوسها أو تشكيلها أو انقسمت على سطرين.
     * وما نُسخ من صفحة العقد فيه الأحرف التي بلا عرض، وهي خانة كذلك.
     */
    public static function restore(string $text): string
    {
        $patterns = ['/'.self::HIDDEN.'{2,}/u'];

        foreach (Templates::LOCALES as $locale) {
            $date = self::words('auto_date', $locale);
            // عبارة التاريخ قد ترد في نص بند، فلا تُعد خانة إلا بأحد قوسيها.
            array_push($patterns, '/'.self::letters(self::words('blank', $locale)).'/iu', '/'.self::letters($date, open: true).'/iu', '/'.self::letters($date, close: true).'/iu');
        }

        return preg_replace($patterns, Document::BLANK, $text);
    }

    /**
     * خانة عُدّل بعض عبارتها وبقي بعضها، مثل «(تُكتب 500 ريال)»: تعود خانة، فلا يُرسل عقد فيه جملة مبتورة.
     * ويُنظر في الجزء الذي تغيّر وحده، فلا يُمس كلام سبقه أو تلاه. والحقل الذي كله خانة يظهر فارغًا، فلا بقية فيه.
     */
    public static function keep(string $before, string $after): string
    {
        $lost = preg_match_all(Document::DOTS, $before) - preg_match_all(Document::DOTS, $after);

        if ($lost <= 0 || self::isWhole($before)) {
            return $after;
        }

        [$head, $changed, $tail] = self::changed($before, $after);

        foreach (self::leftovers($before) as $pattern) {
            if ($lost > 0) {
                $changed = preg_replace($pattern, Document::BLANK, $changed, $lost, $restored);
                $lost -= $restored;
            }
        }

        return $head.$changed.$tail;
    }

    /**
     * ما بقي من أول النص كما هو، ثم ما تغيّر، ثم ما بقي من آخره كما هو.
     * وقوس فُتح فيما تغيّر يُؤخذ إلى قرينه، فلا يُحسب ناقصًا.
     *
     * @return array{string, string, string}
     */
    private static function changed(string $before, string $after): array
    {
        $old = mb_str_split($before);
        $new = mb_str_split($after);
        $most = min(count($old), count($new));

        for ($head = 0; $head < $most && $old[$head] === $new[$head];) {
            $head++;
        }

        for ($tail = 0; $tail < $most - $head && $old[count($old) - 1 - $tail] === $new[count($new) - 1 - $tail];) {
            $tail++;
        }

        $middle = count($new) - $head - $tail;
        [$first, $changed, $last] = [implode('', array_slice($new, 0, $head)), implode('', array_slice($new, $head, $middle)), implode('', array_slice($new, $head + $middle))];

        return preg_match('/\([^()]*$/u', $changed) && preg_match('/^[^()]*\)/u', $last, $close)
            ? [$first, $changed.$close[0], substr($last, strlen($close[0]))]
            : [$first, $changed, $last];
    }

    /**
     * صور ما يبقى من عبارة الخانة: قوس ليس فيه إلا كلماتها، أو قوس منها بلا قرينه،
     * أو قوس فيه أولها أو آخرها وهو كل ما كُتب مكان الخانة.
     *
     * @return list<string>
     */
    private static function leftovers(string $before): array
    {
        $around = preg_split(Document::DOTS, $before);
        $start = '(?:'.implode('|', ['^', ...self::beside(array_slice($around, 0, -1), -2)]).')\s*\K';
        $end = '(?=\s*(?:'.implode('|', ['\p{P}?\s*$', ...self::beside(array_slice($around, 1), 0)]).'))';
        $patterns = [];

        foreach (Templates::LOCALES as $locale) {
            $blank = self::words('blank', $locale);
            [$first, $middle, $last] = [array_slice($blank, 0, 1), array_slice($blank, 1, 2), array_slice($blank, -2)];
            $opened = '(?:'.self::letters($first, open: true).'|'.self::letters($middle, open: true).')';
            $closed = '(?:'.self::letters($last, close: true).'|'.self::letters($middle, close: true).')';
            array_push(
                $patterns,
                '/\((?:\s*(?:'.implode('|', array_map(fn (string $word): string => self::letters([$word]), $blank)).'))+\s*\)/iu',
                '/'.$start.$opened.'(?=[^()]*\)'.$end.')/iu',
                '/'.$start.'\(\s*'.self::letters(array_slice($middle, 0, 1)).'(?=\s*\d[^()]*\)'.$end.')/iu',
                '/'.self::letters($first, open: true).'(?=\s*\d|[^()]*'.self::letters(array_slice($blank, -1), close: true).')/iu',
                '/'.$opened.'(?![^()]*\))/iu',
                '/'.self::letters($last, close: true).$end.'/iu',
                '/(?:^|\))[^()]*?\K'.$closed.'/iu',
            );
        }

        return $patterns;
    }

    /**
     * الكلمتان المجاورتان لكل خانة: من آخر ما قبلها ($from = -2)، أو من أول ما بعدها.
     *
     * @param  list<string>  $parts
     * @return list<string>
     */
    private static function beside(array $parts, int $from): array
    {
        $words = array_map(fn (string $part): array => array_slice(preg_split('/\s+/u', $part, -1, PREG_SPLIT_NO_EMPTY), $from, 2), $parts);

        return array_map(
            fn (array $two): string => implode('\s+', array_map(fn (string $word): string => preg_quote($word, '/'), $two)),
            array_values(array_filter($words)),
        );
    }

    /**
     * كلمات العبارة بلا قوسيها ولا تشكيلها.
     *
     * @return list<string>
     */
    private static function words(string $phrase, string $locale): array
    {
        return explode(' ', preg_replace('/\p{Mn}+/u', '', trim(__('contracts.server.text.'.$phrase, [], $locale), '()')));
    }

    /**
     * كلمات متتالية بلا نظر إلى التشكيل والتطويل والمسافات وحالة الأحرف، وليست جزءًا من كلمة أطول.
     *
     * @param  list<string>  $words
     * @param  bool  $open  يلزم القوس قبلها
     * @param  bool  $close  يلزم القوس بعدها
     */
    private static function letters(array $words, bool $open = false, bool $close = false): string
    {
        $marks = '[\p{Mn}\p{Cf}ـ]*';
        $letters = array_map(fn (string $word): string => implode($marks, array_map(preg_quote(...), mb_str_split($word))).$marks, $words);
        $start = $open ? '\(\s*' : '(?:\(\s*|(?<![\p{L}\p{Mn}]))';
        $end = $close ? '\s*\)' : '(?![\p{L}\p{Mn}-])(?:\s*\))?';

        return $start.implode('\s+', $letters).$end;
    }

    /**
     * المسودة كما تُقرأ في ملفها.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    public static function shown(array $document): array
    {
        $locale = $document['locale'];

        foreach (array_filter(Document::units($document), Document::isBlank(...)) as $unit => $text) {
            $document = Document::write($document, $unit, self::say($text, $locale, $unit));
        }

        return array_replace($document, [
            'project' => self::say($document['project'], $locale),
            'summary' => array_map(fn (array $row): array => [$row[0], self::say((string) $row[1], $locale)], $document['summary']),
        ]);
    }

    private static function phrase(string $text, string $locale, string $unit): string
    {
        return __('contracts.server.text.'.(Document::isDateLine($unit, $text) ? 'auto_date' : 'blank'), [], $locale);
    }
}
