<?php

namespace App\Support\Templates;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;

/**
 * فهرس الرسائل التي ترسلها البوابة الآن، من config/message_templates.php: حقول كل قالب ونصه الأصلي ومتغيراته.
 * النظام الذي لم يُبنَ لا يظهر، وتنضم رسائله حين تُسجَّل فيه.
 */
final class Catalog
{
    /** قالب التحية والختام، ويظهر في كل بريد. */
    public const GENERAL = 'general';

    public const MAX_LINES = 12;

    /**
     * @return list<string>
     */
    public static function keys(MessageChannel $channel): array
    {
        return array_keys(array_filter(config('message_templates.templates'), fn (array $entry, string $key): bool => match ($channel) {
            MessageChannel::Mail => true,
            MessageChannel::Notice => $entry['notice'] ?? true,
            // نصوصها جاهزة، ولا ترسل قبل ربط مزودها.
            default => in_array($key, config('message_templates.short'), true),
        }, ARRAY_FILTER_USE_BOTH));
    }

    public static function has(MessageChannel $channel, string $template): bool
    {
        return in_array($template, self::keys($channel), true) || ($template === self::GENERAL && $channel === MessageChannel::Mail);
    }

    /** نسخ القالب: أربع، ومعها ما لا يختلف بينها إن وُجد. */
    public static function knows(MessageRef $ref): bool
    {
        return self::has($ref->channel, $ref->template) && self::fields($ref) !== [];
    }

    /** لازمة للدخول أو للأمان: لا يتوقف إرسالها ولا تُرسل منها نسخة. */
    public static function isLocked(string $template): bool
    {
        return self::entry($template)['locked'] ?? false;
    }

    /**
     * @return array{key: string, name: string, when: string, system: ?string, to: ?string, recipient: ?string, audiences: list<string>, locked: bool}
     */
    public static function about(string $template): array
    {
        $entry = self::entry($template);
        $to = $entry['to'] ?? null;
        [$name, $when] = __('message_templates.'.$template);

        return [
            'key' => $template, 'name' => $name, 'when' => $when, 'system' => $entry['system'] ?? null, 'to' => $to,
            'recipient' => $to === null ? null : __('message_templates.to.'.$to),
            'audiences' => config('message_templates.audiences')[$to] ?? [], 'locked' => self::isLocked($template),
        ];
    }

    /**
     * @return array<string, Field>
     */
    public static function fields(MessageRef $ref): array
    {
        $fields = match (true) {
            $ref->template === self::GENERAL => GeneralTemplate::fields($ref->variant),
            ! $ref->channel->isConnected() => $ref->variant === MessageVariant::All ? [] : ShortTemplate::fields($ref),
            $ref->channel === MessageChannel::Notice => $ref->variant === MessageVariant::All ? [] : [
                new Field('title', 'line', 200, true), new Field('place', 'line', 150), new Field('action', 'line', 60, true),
            ],
            $ref->variant === MessageVariant::All => self::isLocked($ref->template) ? [] : [new Field('cc', 'emails', 5), new Field('bcc', 'emails', 5)],
            default => self::mailFields(self::entry($ref->template)),
        };

        return array_column(array_map(fn (Field $field): array => [$field->name, $field], $fields), 1, 0);
    }

    /**
     * النص الأصلي بصورته المحفوظة.
     *
     * @return array<string, mixed>
     */
    public static function original(MessageRef $ref): array
    {
        if ($ref->template === self::GENERAL) {
            return GeneralTemplate::original($ref);
        }

        if ($ref->variant === MessageVariant::All) {
            return array_fill_keys(array_keys(self::fields($ref)), []);
        }

        if (! $ref->channel->isConnected()) {
            return ShortTemplate::original($ref);
        }

        $entry = self::entry($ref->template);
        $text = fn (?string ...$keys): string => implode("\n", array_map(fn (?string $key): string => self::lang($ref, $key), $keys));
        $original = $ref->channel === MessageChannel::Notice
            // الإشعار سطر واحد بلا نقطة في آخره.
            ? ['title' => rtrim($text($entry['subject']), '.'), 'place' => self::place($entry, $ref->variant->locale()), 'action' => $text($entry['notice_action'] ?? $entry['action'])]
            : [
                'subject' => $text($entry['subject']), 'lines' => $text(...$entry['lines']), 'after' => $text(...$entry['after'] ?? []),
                'facts' => self::facts($ref, $entry['facts'] ?? []), 'action' => $text($entry['action'] ?? null),
                'hint' => $text($entry['hint'] ?? null), 'note' => $text($entry['note'] ?? null),
            ];

        return array_intersect_key($original, self::fields($ref));
    }

    /**
     * ما يجوز ذكره في نص القالب، واسم كل متغير في المحرر بلغة النسخة.
     *
     * @return array<string, string>
     */
    public static function variables(MessageRef $ref): array
    {
        $entry = self::entry($ref->template);
        $names = $ref->template === self::GENERAL ? GeneralTemplate::VARIABLES : array_values(array_unique([...$entry['vars'], ...array_keys($entry['facts'] ?? []), ...ShortTemplate::extra($ref)]));

        return array_combine($names, array_map(fn (string $name): string => app('translator')->original('message_templates.vars.'.$name, $ref->variant->locale()), $names));
    }

    /**
     * مفاتيح بيانات صندوقه الأصلية.
     *
     * @return list<string>
     */
    public static function factNames(string $template): array
    {
        return array_keys(self::entry($template)['facts'] ?? []);
    }

    /**
     * ما لا يُنشر النص بدونه، وموضعه في النص الأصلي حيث يظهر الخطأ.
     *
     * @return array<string, string>
     */
    public static function required(MessageRef $ref): array
    {
        if ($ref->template === self::GENERAL || $ref->variant === MessageVariant::All) {
            return [];
        }

        if (! $ref->channel->isConnected()) {
            return ShortTemplate::required($ref);
        }

        $original = self::original($ref);
        $body = isset($original['lines']) ? 'lines' : 'title';
        $found = fn (string $name): string => collect(['lines', 'after', 'subject', 'title'])
            ->first(fn (string $field): bool => str_contains($original[$field] ?? '', '{'.$name.'}'), $body);
        $names = array_filter(self::entry($ref->template)['must'], fn (string $name): bool => $body === 'lines' || str_contains($original['title'], '{'.$name.'}'));

        return array_combine($names, array_map($found, $names));
    }

    /**
     * مواضع القالب في ملفات اللغة: لكل مفتاح القالب والحقل، ورقمه إن وُزّع الحقل على أكثر من سطر.
     *
     * @return array<string, array{string, string, int}>
     */
    public static function places(MessageChannel $channel, ?string $template): array
    {
        $entry = $template === null ? [] : self::entry($template);
        $fields = $channel === MessageChannel::Notice
            ? ['title' => 'subject', 'action' => isset($entry['notice_action']) ? 'notice_action' : 'action']
            : ['subject' => 'subject', 'lines' => 'lines', 'after' => 'after', 'action' => 'action', 'hint' => 'hint'];
        $places = $channel === MessageChannel::Mail ? GeneralTemplate::places() : [];

        foreach ($fields as $field => $source) {
            foreach ((array) ($entry[$source] ?? []) as $line => $key) {
                $places[$key] = [$template, $field, $line];
            }
        }

        return $places;
    }

    /**
     * @return array<string, mixed>
     */
    private static function entry(string $template): array
    {
        return config('message_templates.templates')[$template] ?? [];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return list<Field>
     */
    private static function mailFields(array $entry): array
    {
        return array_values(array_filter([
            new Field('subject', 'line', 150, true),
            new Field('lines', 'text', 2000, true),
            isset($entry['after']) ? new Field('after', 'text', 2000) : null,
            ($entry['facts'] ?? null) === null ? null : new Field('facts', 'facts', 60),
            isset($entry['action']) ? new Field('action', 'line', 60, true) : null,
            isset($entry['hint']) ? new Field('hint', 'line', 200) : null,
            new Field('note', 'line', 300),
        ]));
    }

    private static function lang(MessageRef $ref, ?string $key): string
    {
        return $key === null ? '' : Wording::fromLang(app('translator')->original($key, $ref->variant->locale()), array_keys(self::variables($ref)));
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private static function place(array $entry, string $locale): string
    {
        return implode(app('translator')->original('meetings.comma', $locale), array_map(fn (string $name): string => '{'.$name.'}', $entry['place']));
    }

    /**
     * @param  array<string, string>  $facts
     * @return list<array{key: string, label: string}>
     */
    private static function facts(MessageRef $ref, array $facts): array
    {
        return array_map(fn (string $key, string $label): array => ['key' => $key, 'label' => self::lang($ref, $label)], array_keys($facts), $facts);
    }
}
