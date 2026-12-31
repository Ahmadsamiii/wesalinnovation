<?php

namespace App\Support\Templates;

use App\Enums\MessageVariant;

/** ما يمنع نشر نسخة: خطأ واحد لكل حقل، بلغة الصفحة. */
final class MessageCheck
{
    /**
     * @param  array<string, mixed>  $content
     * @return array<string, string>
     */
    public static function errors(MessageRef $ref, array $content): array
    {
        $fields = Catalog::fields($ref);
        $variables = Catalog::variables($ref);
        $errors = [];

        foreach (array_intersect_key($content, $fields) as $name => $value) {
            $error = match ($fields[$name]->type) {
                'line', 'text' => self::text($fields[$name], $value, $variables),
                'facts' => self::facts($value, $variables, $fields[$name]->max),
                'emails' => self::emails($value, $fields[$name]->max),
                'url', 'phone', 'email' => self::link($fields[$name], $value),
                default => null,
            } ?? self::foreign($ref, $value) ?? self::misplaced($ref, $name, $value, $variables);

            if ($error !== null) {
                $errors[$name] = $error;
            }
        }

        return $errors + self::missing($ref, $content + Catalog::original($ref), $variables);
    }

    /**
     * @param  array<string, string>  $variables
     */
    private static function text(Field $field, string $text, array $variables): ?string
    {
        // ما يُكتب بين القوسين يُقاس باسمه في المحرر لا بمفتاحه.
        $size = mb_strlen(Wording::toEditor($text, $variables));
        $unknown = array_values(array_diff(Wording::names($text), array_keys($variables)))[0] ?? null;

        return match (true) {
            $field->required && $text === '' => self::say('required'),
            $size > $field->max => self::say('long', ['max' => $field->max]),
            $field->type === 'line' && preg_match('/\R/u', $text) === 1 => self::say('one_line'),
            substr_count($text, "\n") >= Catalog::MAX_LINES => self::say('many_lines', ['max' => Catalog::MAX_LINES]),
            self::hasTag($text) => self::say('html'),
            $unknown !== null => self::say('unknown', ['name' => $unknown]),
            preg_match('/[{}]/', (string) preg_replace(Wording::TOKEN, '', $text)) === 1 => self::say('braces'),
            default => null,
        };
    }

    /**
     * @param  list<array{key: string, label: string}>  $facts
     * @param  array<string, string>  $variables
     */
    private static function facts(array $facts, array $variables, int $max): ?string
    {
        foreach ($facts as $fact) {
            $error = match (true) {
                ! isset($variables[$fact['key']]) => self::say('fact'),
                $fact['label'] === '' => self::say('required'),
                mb_strlen($fact['label']) > $max => self::say('long', ['max' => $max]),
                preg_match('/\R/u', $fact['label']) === 1 => self::say('one_line'),
                self::hasTag($fact['label']) => self::say('html'),
                preg_match('/[{}*]/', $fact['label']) === 1 => self::say('plain'),
                default => null,
            };

            if ($error !== null) {
                return $error;
            }
        }

        $keys = array_column($facts, 'key');

        return count($keys) === count(array_unique($keys)) ? null : self::say('fact_twice');
    }

    /**
     * @param  list<string>  $emails
     */
    private static function emails(array $emails, int $max): ?string
    {
        $wrong = array_filter($emails, fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190);

        return $wrong === [] && count($emails) <= $max ? null : self::say('emails', ['max' => $max]);
    }

    private static function link(Field $field, string $link): ?string
    {
        return $link === '' || (mb_strlen($link) <= $field->max && ContactLink::isValid($field->name, $link))
            ? null : self::say(['url' => 'link', 'phone' => 'phone', 'email' => 'email'][$field->type]);
    }

    /** الإنجليزية بلا حرف عربي. */
    private static function foreign(MessageRef $ref, mixed $value): ?string
    {
        $text = is_array($value) ? implode(' ', array_column($value, 'label')) : (string) $value;

        return $ref->variant !== MessageVariant::All && $ref->variant->locale() === 'en' && preg_match('/\p{Arabic}/u', $text) === 1 ? self::say('arabic') : null;
    }

    /**
     * في القالب العام لكل متغير حقوله، وفي غيرها يصل بقوسيه.
     *
     * @param  array<string, string>  $variables
     */
    private static function misplaced(MessageRef $ref, string $field, mixed $value, array $variables): ?string
    {
        $wrong = $ref->template === Catalog::GENERAL && is_string($value) ? array_values(array_diff(Wording::names($value), [GeneralTemplate::takes($field)])) : [];

        return $wrong === [] ? null : self::say('misplaced', ['name' => $variables[$wrong[0]] ?? $wrong[0]]);
    }

    /**
     * @param  array<string, mixed>  $content
     * @param  array<string, string>  $variables
     * @return array<string, string>
     */
    private static function missing(MessageRef $ref, array $content, array $variables): array
    {
        $text = implode(' ', array_filter(array_intersect_key($content, array_flip(['subject', 'title', 'text', 'lines', 'after'])), is_string(...)));
        $lost = array_filter(Catalog::required($ref), fn (string $field, string $name): bool => ! str_contains($text, '{'.$name.'}'), ARRAY_FILTER_USE_BOTH);

        return array_reduce(array_keys($lost), fn (array $errors, string $name): array => $errors + [$lost[$name] => self::say('missing', ['name' => $variables[$name]])], []);
    }

    private static function hasTag(string $text): bool
    {
        return preg_match('~<\s*[/!?a-z]~i', $text) === 1;
    }

    /**
     * @param  array<string, string|int>  $with
     */
    private static function say(string $error, array $with = []): string
    {
        return __('message_templates.errors.'.$error, $with);
    }
}
