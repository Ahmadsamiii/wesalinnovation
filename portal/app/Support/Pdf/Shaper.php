<?php

namespace App\Support\Pdf;

/**
 * يحوّل حروف مقطع واحد (اتجاه واحد وخط واحد) إلى رسوم الخط: شكل كل حرف بحسب موضعه من
 * الكلمة، ثم الحروف المدمجة، ثم موضع كل رسم. القواعد من جداول الخط نفسه كما بناها
 * tools/pdf-fonts.py، والنتيجة مطابقة لما يرسمه المتصفح.
 */
class Shaper
{
    /** حروف تتصل بما قبلها ولا تتصل بما بعدها. */
    private const RIGHT_JOINING = 'آأؤإاةدذرزوٱڈڑژۀے';

    private const NOT_JOINING = 'ء۔';

    /** ترتيب التشكيل حين يجتمع أكثر من علامة على حرف: الشدة أولًا. */
    private const MARK_ORDER = ['ّ' => 1, 'ً' => 2, 'ٌ' => 3, 'ٍ' => 4, 'َ' => 5, 'ُ' => 6, 'ِ' => 7, 'ْ' => 8, 'ٰ' => 9];

    private const ZWJ = "\u{200D}";

    /** محارف تضبط الوصل أو الاتجاه، ولا رسم لها. */
    private const FORMATTING = [self::ZWJ => true, "\u{200C}" => true, "\u{200E}" => true, "\u{200F}" => true, "\u{061C}" => true];

    /** حروف لا يحويها الخط، ورسمها فيه بحرف يقابلها. منها مسافات وشرطة لا ينقسم عندها السطر. */
    private const ALIASES = ["\u{00A0}" => ' ', "\u{2007}" => ' ', "\u{2009}" => ' ', "\u{202F}" => ' ', "\u{2011}" => '-',
        'ک' => 'ك', 'ی' => 'ي', 'ہ' => 'ه'];

    private static ?array $tables = null;

    private array $data;

    /** @var array<int, int> */
    private array $glyphs;

    /** @var array<int, int> رقم الحرف الذي جاء منه كل رسم. */
    private array $clusters;

    /** @var array<int, ?string> */
    private array $forms;

    public function __construct()
    {
        $this->data = self::tables();
    }

    /**
     * @param  list<string>  $chars
     * @return list<string> ما لا رسم له في الخط، دون تكرار.
     */
    public static function missing(array $chars): array
    {
        $known = self::tables()['cmap'];

        return array_values(array_unique(array_filter(
            $chars, fn (string $char) => ! isset(self::FORMATTING[$char]) && ! isset($known[mb_ord(self::ALIASES[$char] ?? $char)]),
        )));
    }

    /** @return array<int, string> نص كل رسم، ليُنسخ من الملف ويُبحث فيه. */
    public function text(): array
    {
        return $this->data['text'];
    }

    /**
     * @param  list<string>  $chars  بترتيب القراءة.
     * @return list<array{int, int, int, int, int, ?int}> بترتيب القراءة: الرسم، ورقم الحرف، والعرض،
     *                                                    والإزاحتان، والرسم الفارغ الذي يحمل نص التشكيل.
     */
    public function shape(array $chars, Font $font, bool $rtl): array
    {
        $this->load($rtl ? Bidi::mirror($chars) : $chars);

        foreach ([...$this->data['compose'], ...($rtl ? $this->data['local'] : [])] as $lookup) {
            $this->substitute($lookup);
        }

        foreach ($this->data['forms'] as $form => $lookup) {
            $this->applyForm($form, $this->data['lookups'][$lookup][2]);
        }

        foreach ($this->data['ligate'] as $lookup) {
            $this->substitute($lookup);
        }

        $placed = (new Positioner($this->data['marks'], $this->data['sets']))->place($this->glyphs, $this->clusters, $font);

        return array_map(fn (array $row) => [...$row, $this->data['ghosts'][$row[0]] ?? null], $placed);
    }

    /** الجداول ثابتة، فتُقرأ مرة واحدة مهما تكرر السؤال عن الحروف. */
    private static function tables(): array
    {
        return self::$tables ??= require resource_path('pdf/shaping.php');
    }

    /** @param list<string> $chars */
    private function load(array $chars): void
    {
        if (($missing = self::missing($chars)) !== []) {
            throw new UnsupportedText($missing);
        }

        $order = $this->sortMarks($chars);
        $forms = $this->joiningForms($chars);
        $this->glyphs = $this->clusters = $this->forms = [];

        foreach ($order as $index) {
            $char = $chars[$index];

            if (isset(self::FORMATTING[$char])) {
                continue;
            }

            $char = self::ALIASES[$char] ?? $char;
            $this->glyphs[] = $this->data['cmap'][mb_ord($char)];
            $this->clusters[] = $index;
            $this->forms[] = $forms[$index];
        }
    }

    /** @return list<int> */
    private function sortMarks(array $chars): array
    {
        $order = array_keys($chars);
        $count = count($chars);

        for ($i = 0; $i < $count; $i++) {
            $end = $i;

            while ($end < $count && isset(self::MARK_ORDER[$chars[$end]])) {
                $end++;
            }

            if ($end - $i > 1) {
                $marks = array_slice($order, $i, $end - $i);
                usort($marks, fn (int $a, int $b) => self::MARK_ORDER[$chars[$a]] <=> self::MARK_ORDER[$chars[$b]]);
                array_splice($order, $i, $end - $i, $marks);
            }

            $i = max($i, $end - 1);
        }

        return $order;
    }

    /** @return list<?string> */
    private function joiningForms(array $chars): array
    {
        $forms = array_fill(0, count($chars), null);
        $previous = null;
        $joined = false;

        foreach ($chars as $i => $char) {
            $type = self::joining($char);

            if ($type === 'T') {
                continue;
            }

            $connects = $previous !== null && $type !== 'U' && self::joining($chars[$previous]) === 'D';

            if ($connects) {
                $forms[$previous] = $joined ? 'medi' : 'init';
                $forms[$i] = 'fina';
            }

            $joined = $connects;
            $previous = $i;
        }

        return $forms;
    }

    private static function joining(string $char): string
    {
        static $known = [];

        return $known[$char] ??= match (true) {
            preg_match('/^[\p{M}\x{200E}\x{200F}\x{061C}]$/u', $char) === 1 => 'T',
            $char === 'ـ', $char === self::ZWJ => 'D',
            str_contains(self::NOT_JOINING, $char) => 'U',
            str_contains(self::RIGHT_JOINING, $char) => 'R',
            preg_match('/^(?=\p{L})\p{Arabic}$/u', $char) === 1 => 'D',
            default => 'U',
        };
    }

    private function applyForm(string $form, array $map): void
    {
        foreach ($this->forms as $i => $wanted) {
            if ($wanted === $form) {
                $this->glyphs[$i] = $map[$this->glyphs[$i]] ?? $this->glyphs[$i];
            }
        }
    }

    private function substitute(int $lookup): void
    {
        $body = $this->data['lookups'][$lookup][2];

        // العدد يتغيّر مع كل دمج، فلا يُحسب مرة واحدة.
        for ($i = 0; $i < count($this->glyphs); $i++) {
            if (isset($body[$this->glyphs[$i]])) {
                $i = max($i, $this->apply($lookup, $i));
            }
        }
    }

    /** يطبّق القاعدة على الرسم $i، ويعيد موضع آخر رسم شملته. */
    private function apply(int $lookup, int $i): int
    {
        [$kind, $skipMarks, $body] = $this->data['lookups'][$lookup];
        $rules = $body[$this->glyphs[$i]] ?? null;

        if ($rules === null) {
            return $i;
        }

        if ($kind === 'SingleSubst') {
            $this->glyphs[$i] = $rules;

            return $i;
        }

        return $kind === 'LigatureSubst' ? $this->ligate($rules, $i, $skipMarks) : $this->contextual($rules, $i, $skipMarks);
    }

    private function ligate(array $rules, int $i, bool $skipMarks): int
    {
        foreach ($rules as [$parts, $ligature]) {
            $matched = [];
            $at = $i;

            foreach ($parts as $part) {
                $at = $this->step($at, 1, $skipMarks);

                if ($at === null || $this->glyphs[$at] !== $part) {
                    continue 2;
                }

                $matched[] = $at;
            }

            $this->glyphs[$i] = $ligature;

            foreach (array_reverse($matched) as $at) {
                array_splice($this->glyphs, $at, 1);
                array_splice($this->clusters, $at, 1);
                array_splice($this->forms, $at, 1);
            }

            return $i;
        }

        return $i;
    }

    private function contextual(array $rules, int $i, bool $skipMarks): int
    {
        foreach ($rules as [$before, $input, $after, $records]) {
            $matched = $this->matchAhead($i, $input, $skipMarks);

            if ($matched === null
                || $this->matchAhead(end($matched), $after, $skipMarks) === null
                || ! $this->matchBehind($i, $before, $skipMarks)) {
                continue;
            }

            foreach ($records as [$position, $lookup]) {
                $this->apply($lookup, $matched[$position]);
            }

            return end($matched);
        }

        return $i;
    }

    /** @return ?list<int> مواضع الرسوم المطابقة، وأولها $i. */
    private function matchAhead(int $i, array $sets, bool $skipMarks): ?array
    {
        $matched = [$i];

        foreach ($sets as $set) {
            $i = $this->step($i, 1, $skipMarks);

            if ($i === null || ! isset($this->data['sets'][$set][$this->glyphs[$i]])) {
                return null;
            }

            $matched[] = $i;
        }

        return $matched;
    }

    private function matchBehind(int $i, array $sets, bool $skipMarks): bool
    {
        foreach ($sets as $set) {
            $i = $this->step($i, -1, $skipMarks);

            if ($i === null || ! isset($this->data['sets'][$set][$this->glyphs[$i]])) {
                return false;
            }
        }

        return true;
    }

    private function step(int $i, int $direction, bool $skipMarks): ?int
    {
        do {
            $i += $direction;
        } while ($skipMarks && isset($this->glyphs[$i], $this->data['marks'][$this->glyphs[$i]]));

        return isset($this->glyphs[$i]) ? $i : null;
    }
}
