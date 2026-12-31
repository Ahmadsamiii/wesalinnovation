<?php

namespace App\Support\Templates;

use Closure;

/**
 * نص القالب بين ثلاث صور: في ملفات اللغة «:project» و<b>، وفي المحرر «{اسم المشروع}» و*كلمة*،
 * ويُحفظ «{project}» و*كلمة* فلا يتأثر المحفوظ بتغيير اسم متغير.
 */
final class Wording
{
    public const TOKEN = '/\{([^{}\n]*)\}/u';

    private const BOLD = '/\*(?=\S)([^*\n]+?)(?<=\S)\*/u';

    /**
     * @param  list<string>  $names
     */
    public static function fromLang(string $text, array $names): string
    {
        $tokens = array_combine(array_map(fn (string $name): string => ':'.$name, $names), array_map(fn (string $name): string => '{'.$name.'}', $names));

        return strtr($text, $tokens + ['<b>' => '*', '</b>' => '*']);
    }

    /**
     * @param  array<string, string>  $variables  المفتاح واسمه في المحرر
     */
    public static function toEditor(string $text, array $variables): string
    {
        return self::tokens($text, fn (string $name): ?string => $variables[$name] ?? null);
    }

    /**
     * ما لا يُعرف يبقى كما كُتب، فيظهر خطؤه عند التحقق.
     *
     * @param  array<string, string>  $variables
     */
    public static function fromEditor(string $text, array $variables): string
    {
        $keys = array_flip(array_map(mb_strtolower(...), $variables));

        return self::tokens($text, fn (string $name): ?string => $keys[mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)))] ?? null);
    }

    /** الكلمة بين نجمتين تصل بخط غامق. */
    public static function bold(string $text): string
    {
        return (string) preg_replace(self::BOLD, '<b>$1</b>', $text);
    }

    /** للموضوع والزر وما لا تنسيق فيه. */
    public static function flat(string $text): string
    {
        return (string) preg_replace(self::BOLD, '$1', $text);
    }

    /**
     * ما لا قيمة له يُحذف مع المسافة قبله.
     *
     * @param  Closure(string): string  $value
     */
    public static function fill(string $text, Closure $value): string
    {
        return (string) preg_replace_callback('/( ?)\{([^{}\n]*)\}/u', function (array $found) use ($value): string {
            $filled = $value($found[2]);

            return $filled === '' ? '' : $found[1].$filled;
        }, $text);
    }

    /**
     * @return list<string>
     */
    public static function names(string $text): array
    {
        preg_match_all(self::TOKEN, $text, $found);

        return array_values(array_unique($found[1]));
    }

    /** أسطر النص بلا فراغ حولها ولا سطر خالٍ. */
    public static function lines(string $text): string
    {
        return implode("\n", array_filter(array_map(trim(...), preg_split('/\R/u', $text)), fn (string $line): bool => $line !== ''));
    }

    /**
     * @param  Closure(string): ?string  $other
     */
    private static function tokens(string $text, Closure $other): string
    {
        return (string) preg_replace_callback(self::TOKEN, function (array $found) use ($other): string {
            $name = $other($found[1]);

            return $name === null ? $found[0] : '{'.$name.'}';
        }, $text);
    }
}
