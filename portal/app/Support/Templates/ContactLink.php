<?php

namespace App\Support\Templates;

/** روابط التواصل أسفل البريد: تُكتب في المحرر كما تُقرأ، وتُحفظ رابطًا كاملًا. */
final class ContactLink
{
    private const PREFIXES = ['tel:', 'mailto:', 'https://wa.me/', 'https://'];

    /** «+966500000000» من tel، و«example.sa» من رابط الموقع. */
    public static function shown(string $link): string
    {
        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($link, $prefix)) {
                return ($prefix === 'https://wa.me/' ? '+' : '').substr($link, strlen($prefix));
            }
        }

        return $link;
    }

    /** ما لا يصح يُحفظ كما كُتب فيظهر خطؤه. والفارغ يُخفي أيقونته. */
    public static function stored(string $field, string $typed): string
    {
        $digits = strtr((string) preg_replace('/[\s()-]+/u', '', $typed), array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'), range(0, 9)));

        return match (true) {
            $typed === '' => '',
            $field === 'link_phone' => 'tel:'.preg_replace('/^tel:/', '', $digits),
            $field === 'link_whatsapp' => 'https://wa.me/'.ltrim((string) preg_replace('~^https://wa\.me/~', '', $digits), '+'),
            $field === 'link_mail' => 'mailto:'.preg_replace('/^mailto:/', '', mb_strtolower($typed)),
            default => 'https://'.preg_replace('~^https?://~i', '', $typed),
        };
    }

    public static function isValid(string $field, string $link): bool
    {
        return match ($field) {
            'link_phone' => preg_match('/^tel:\+\d{8,15}$/', $link) === 1,
            'link_whatsapp' => preg_match('~^https://wa\.me/\d{8,15}$~', $link) === 1,
            'link_mail' => filter_var(substr($link, strlen('mailto:')), FILTER_VALIDATE_EMAIL) !== false,
            default => preg_match('~^https://[a-z0-9-]+(\.[a-z0-9-]+)+(/[\w./%@?=&+#\~-]*)?$~i', $link) === 1,
        };
    }
}
