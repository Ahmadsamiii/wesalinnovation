<?php

namespace App\Support\Templates;

/**
 * ما بين نموذج التعديل والمحفوظ: يُحفظ ما اختلف عن الأصل وحده، وبمفاتيح المتغيرات لا أسمائها.
 * لا يُرفض هنا شيء: النص الخاطئ يبقى في المسودة حتى يُصحح، ويمنع نشرها MessageCheck.
 */
final class FormInput
{
    /** أقصى ما يُحفظ في مسودة، وهو فوق حد كل حقل فيظهر خطأ الطول بدل قطع النص بلا تنبيه. */
    private const KEPT = 6000;

    private const MAX_FACTS = 30;

    /**
     * محتوى النسخة بعد ما وصل من النموذج. الحقل الغائب يبقى كما كان، والفارغ null يعود إلى أصله.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    public static function merge(MessageRef $ref, array $input, array $current): array
    {
        $original = Catalog::original($ref);
        $variables = Catalog::variables($ref);
        $content = [];

        foreach (Catalog::fields($ref) as $name => $field) {
            $value = array_key_exists($name, $input) ? self::value($field, $input[$name], $variables) : $current[$name] ?? null;

            if ($value !== null && $value !== $original[$name]) {
                $content[$name] = $value;
            }
        }

        return $content;
    }

    /**
     * قيم الحقول كما تظهر في المحرر.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public static function shown(MessageRef $ref, array $content): array
    {
        $variables = Catalog::variables($ref);
        $shown = [];

        foreach (array_intersect_key(Catalog::fields($ref), $content) as $name => $field) {
            $shown[$name] = match ($field->type) {
                'line', 'text' => Wording::toEditor($content[$name], $variables),
                'emails' => implode(', ', $content[$name]),
                'url', 'phone', 'email' => ContactLink::shown($content[$name]),
                default => $content[$name],
            };
        }

        return $shown;
    }

    /**
     * @param  array<string, string>  $variables
     */
    private static function value(Field $field, mixed $value, array $variables): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($field->type) {
            'switch' => filter_var($value, FILTER_VALIDATE_BOOL),
            'facts' => self::facts(is_array($value) ? $value : []),
            'emails' => self::emails($value),
            'url', 'phone', 'email' => ContactLink::stored($field->name, trim(self::plain($value))),
            'text' => Wording::lines(Wording::fromEditor(self::plain($value), $variables)),
            default => self::line($field, Wording::fromEditor(trim(self::plain($value)), $variables)),
        };
    }

    /** الإشعار بلا نقطة في آخره، كما يظهر في قائمته. */
    private static function line(Field $field, string $text): string
    {
        return $field->name === 'title' ? rtrim($text, '.') : $text;
    }

    /**
     * @param  array<array-key, mixed>  $rows
     * @return list<array{key: string, label: string}>
     */
    private static function facts(array $rows): array
    {
        $rows = array_filter(array_slice(array_values($rows), 0, self::MAX_FACTS), is_array(...));

        return array_values(array_map(fn (array $row): array => [
            'key' => mb_substr(self::plain($row['key'] ?? ''), 0, 40), 'label' => trim(self::plain($row['label'] ?? '')),
        ], $rows));
    }

    /**
     * @return list<string>
     */
    private static function emails(mixed $value): array
    {
        $typed = is_array($value) ? implode(',', array_filter($value, is_string(...))) : self::plain($value);

        return array_values(array_unique(array_filter(array_map(mb_strtolower(...), preg_split('/[\s,،;؛]+/u', $typed)), fn (string $email): bool => $email !== '')));
    }

    /** نص سليم الترميز بلا رموز تحكم غير السطر الجديد. */
    private static function plain(mixed $value): string
    {
        $text = is_scalar($value) ? mb_scrub((string) $value) : '';

        return mb_substr((string) preg_replace('/[^\P{Cc}\n\r\t]/u', '', $text), 0, self::KEPT);
    }
}
