<?php

namespace App\Support\Templates;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;

/** القالب العام: التحية، وما حول الزر، والختام، وروابط التواصل، والمرسل. */
final class GeneralTemplate
{
    public const VARIABLES = ['name', 'year'];

    /** الحقل ومتغيره. ما ليس هنا نص ثابت لا يُملأ فيه شيء. */
    private const TAKES = ['morning' => 'name', 'afternoon' => 'name', 'evening' => 'name', 'formal' => 'name', 'rights' => 'year'];

    private const LINK_TYPES = ['phone' => 'phone', 'whatsapp' => 'phone', 'mail' => 'email'];

    /**
     * @return list<Field>
     */
    public static function fields(MessageVariant $variant): array
    {
        if ($variant === MessageVariant::All) {
            $links = array_keys(config('portal.links'));

            return [...array_map(fn (string $name): Field => new Field('link_'.$name, self::LINK_TYPES[$name] ?? 'url', 200), $links), new Field('copy', 'emails', 5)];
        }

        return array_values(array_filter([
            new Field('salam', 'switch'),
            new Field('morning', 'line', 120, true),
            // «مساء الخير» في العربية لما بعد الظهر كله، وفي الإنجليزية تحيتان.
            $variant->locale() === 'en' ? new Field('afternoon', 'line', 120, true) : null,
            new Field('evening', 'line', 120, true),
            new Field('formal', 'line', 120, true),
            new Field('honorific', 'switch'),
            new Field('press', 'line', 120, true),
            // من لم يُعرف جنسه تصله نسخة المذكر.
            $variant->look() === 'm' ? new Field('press_x', 'line', 120, true) : null,
            new Field('link_hint', 'line', 200, true),
            new Field('signoff', 'line', 120, true),
            new Field('signer', 'line', 150, true),
            new Field('rights', 'line', 200, true),
            new Field('sender', 'line', 100, true),
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public static function original(MessageRef $ref): array
    {
        if ($ref->variant === MessageVariant::All) {
            $links = config('portal.links');

            return array_combine(array_map(fn (string $name): string => 'link_'.$name, array_keys($links)), $links)
                + ['copy' => array_values(array_filter([config('portal.copy_to')]))];
        }

        $texts = array_map(function (array $keys) use ($ref): string {
            $key = $ref->variant->look() === 'f' ? $keys[1] ?? $keys[0] : $keys[0];

            return Wording::fromLang(app('translator')->original($key, $ref->variant->locale()), self::VARIABLES);
        }, config('message_templates.general'));

        return array_intersect_key(['salam' => true, 'honorific' => true, 'sender' => self::sender($ref->variant->locale())] + $texts, Catalog::fields($ref));
    }

    public static function takes(string $field): ?string
    {
        return self::TAKES[$field] ?? null;
    }

    /** اسم المرسل الأصلي من إعداد البريد. والإنجليزية بلا حرف عربي، فتحمل الاسم الإنجليزي للشركة. */
    public static function sender(string $locale): string
    {
        $name = (string) config('mail.from.name');

        return $locale === 'en' && preg_match('/\p{Arabic}/u', $name) === 1 ? app('translator')->original('portal.mail.signer', 'en') : $name;
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function places(): array
    {
        $places = [];

        foreach (config('message_templates.general') as $field => $keys) {
            foreach ($keys as $key) {
                $places[$key] = [Catalog::GENERAL, $field, 0];
            }
        }

        return $places;
    }

    /**
     * عناوين نسخة كل الرسائل.
     *
     * @return list<string>
     */
    public static function copies(): array
    {
        return Overrides::of(new MessageRef(MessageChannel::Mail, Catalog::GENERAL))['copy'] ?? array_values(array_filter([config('portal.copy_to')]));
    }
}
