<?php

namespace App\Support\Templates;

use Illuminate\Translation\Translator;

/** مترجم Laravel نفسه، وأثناء بناء بريد أو إشعار يعيد النص المنشور من «قوالب الرسائل» بدل نص ملف اللغة. */
class MessageTranslator extends Translator
{
    public static function over(Translator $base): self
    {
        $translator = new self($base->getLoader(), $base->getLocale());
        $translator->setFallback($base->getFallback());

        return $translator;
    }

    /**
     * @param  string  $key
     * @param  array<string, mixed>  $replace
     * @param  string|null  $locale
     * @param  bool  $fallback
     * @return string|array<array-key, mixed>
     */
    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        $line = parent::get($key, $replace, $locale, $fallback);

        return MessageScope::current()?->text((string) $key, $line, $replace, $locale ?: $this->locale) ?? $line;
    }

    /** نص ملف اللغة نفسه. */
    public function original(string $key, string $locale): string
    {
        $line = parent::get($key, [], $locale);

        return is_string($line) ? $line : '';
    }
}
