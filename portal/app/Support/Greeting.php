<?php

namespace App\Support;

use App\Enums\Honorific;
use App\Models\User;
use App\Support\Templates\MessageScope;

/**
 * سطر المخاطبة في الرسائل: «سعادة م. الاسم الكامل» في الرسمية، و«صباح الخير م. الاسم
 * الأول» في رسائل المستخدمين. الصباح من 12:00 ليلًا إلى 11:59 بتوقيت الرياض.
 */
class Greeting
{
    /** اختصار أو لقب مكتوب في أول الاسم («م/»، «أ.د»، «دكتور»)، فلا يُضاف فوقه لقب ثانٍ. */
    private const WRITTEN = '/^(?:أ\s?\.\s?د(?=[\s.\/])|[مدأا](?=\s?[.\/])|(?:(?:ال)?(?:مهندسة?|دكتورة?|أستاذة?)|(?:Eng|Dr|Mr|Mrs|Ms|Prof)\b)(?=[\s.\/]|$))[\s.\/]*/u';

    /** لقب مقام مكتوب («صاحب السمو»، «معالي الدكتور»، «الشيخ»): يبقى الاسم كما كُتب بلا «سعادة». */
    private const PROTOCOL = '/^(?:صاحبة?\s|سمو\s|معالي\s+(?:(?:ال(?:دكتور|أستاذ|مهندس|وزير|شيخ))|[دأ]\s?\.)|فضيلة\s+الشيخ|الشيخة?[\s\/]|Sheikha?\s)/u';

    /** ما يغني عنه اللقب المختار، فيُحذف من أول الاسم حتى لا يتكرر. */
    private const REPEATED = [
        'hrh' => '/^(?:(?:صاحبة?\s+)?(?:ال)?سمو(?:\s+الملكي)?\s+)?(?:(?:الأميرة|الأمير|Princess|Prince)\s+)?/u',
        'hh' => '/^(?:(?:صاحبة?\s+)?(?:ال)?سمو\s+)?(?:(?:الأميرة|الأمير|Princess|Prince)\s+)?/u',
        'mali' => '/^معالي\s+/u',
        'fadl' => '/^فضيلة\s+(?:الشيخ\s+)?/u',
        'sheikh' => '/^(?:الشيخة?|Sheikha?)[\s\/]+/u',
    ];

    private const PROFESSIONAL = [Honorific::Professor, Honorific::Doctor, Honorific::Engineer, Honorific::Teacher];

    /** أسماء أولى من كلمتين. */
    private const COMPOUND = ['عبد', 'أبو', 'ابو', 'Abd', 'Abdul', 'Abu'];

    public static function formal(User $user): string
    {
        [$title, $name] = self::parts($user);
        $honorific = $user->honorific;

        if ($name === '') {
            return self::unnamed($user, 'portal.mail.formal_unnamed.'.($user->gender?->look() ?? 'x'));
        }

        $key = match (true) {
            (bool) $honorific?->isHighness() => 'portal.mail.formal_highness.'.$user->look(),
            (bool) $honorific?->isAlwaysFormal(), self::standsAlone($user) => 'portal.mail.formal_bare',
            $honorific === Honorific::Sheikh => 'portal.mail.formal_sheikh',
            default => 'portal.mail.formal',
        };

        return __($key, ['name' => trim($title.' '.$name)]);
    }

    /** الاسم بلقبه كما يُكتب بين الناس، مثل «م. أحمد». */
    public static function titled(User $user): string
    {
        [$title, $name] = self::parts($user);

        return trim($title.' '.$name);
    }

    public static function daily(User $user): string
    {
        [$title, $name] = self::parts($user);
        $hour = now('Asia/Riyadh')->hour;
        $key = $hour < 12 ? 'portal.mail.morning' : 'portal.mail.evening';

        if ($name === '') {
            return self::unnamed($user, $key.'_unnamed');
        }

        // للإنجليزية تحية للعصر تُعدَّل وحدها في القالب العام.
        $key = app()->getLocale() === 'en' && $hour >= 12 && $hour < 17 ? 'portal.mail.afternoon' : $key;

        return __($key, ['name' => trim($title.' '.(self::standsAlone($user) ? $name : self::first($name)))]);
    }

    private static function first(string $name): string
    {
        $words = preg_split('/\s+/u', $name);
        $count = in_array($words[0], self::COMPOUND, true) ? 2 : 1;

        // مثل «Abd Al Rahman».
        if ($count === 2 && in_array(mb_strtolower($words[1] ?? ''), ['al', 'ar', 'ul'], true)) {
            $count = 3;
        }

        return implode(' ', array_slice($words, 0, $count));
    }

    /** من لا اسم له بلغة الرسالة: أصحاب المقام يبقى لهم لقبهم. */
    private static function unnamed(User $user, string $fallback): string
    {
        $honorific = $user->honorific;

        return $honorific?->isAlwaysFormal() ? __('portal.mail.address_only.'.$honorific->value) : __($fallback);
    }

    private static function standsAlone(User $user): bool
    {
        return $user->honorific === null && preg_match(self::PROTOCOL, trim(self::nameOf($user))) === 1;
    }

    /**
     * اللقب المختار يغلب المكتوب في الاسم. ومن لم يختر يبقى لقبه المكتوب إن وُجد.
     *
     * @return array{string, string} اللقب ثم الاسم بلا لقب.
     */
    private static function parts(User $user): array
    {
        $name = trim(self::nameOf($user));

        if (self::standsAlone($user)) {
            return ['', $name];
        }

        $repeated = self::REPEATED[$user->honorific?->value] ?? null;
        $name = $repeated === null ? $name : preg_replace($repeated, '', $name);
        $written = preg_match(self::WRITTEN, $name, $found) === 1 ? $found[0] : '';
        $name = trim(mb_substr($name, mb_strlen($written)));

        if ($name === '') {
            return ['', ''];
        }

        if ($user->honorific === null && $written !== '') {
            $title = rtrim($written, ' /');

            return [mb_strlen($title) === 1 ? $title.'.' : $title, $name];
        }

        return [self::title($user), $name];
    }

    /** بالإنجليزية بلا حرف عربي، ولا يُخمَّن اسم من البريد: من لا اسم لاتينيًا له يُخاطب بلا اسم. */
    private static function nameOf(User $user): string
    {
        if (app()->getLocale() !== 'en') {
            return $user->name;
        }

        $name = $user->name_en ?: $user->name;

        return preg_match('/\p{Arabic}/u', $name) === 1 ? '' : $name;
    }

    private static function title(User $user): string
    {
        $honorific = $user->honorific ?? Honorific::Teacher;

        // اللقب المهني يُترك إن أُوقف ذكره في القالب العام. ولقب المقام يبقى.
        if (in_array($honorific, self::PROFESSIONAL, true) && MessageScope::current()?->general('honorific') === false) {
            return '';
        }

        // الإنجليزية لا لقب محايد لها: من لم يُعرف جنسه يُخاطب باسمه.
        if ($honorific === Honorific::Teacher && $user->gender === null && app()->getLocale() === 'en') {
            return '';
        }

        return __('portal.title.'.$honorific->value.'.'.$user->look());
    }
}
