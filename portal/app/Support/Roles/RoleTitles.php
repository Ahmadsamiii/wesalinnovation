<?php

namespace App\Support\Roles;

use App\Enums\PortalSystem;
use App\Models\User;

/** ألقاب الأدوار داخل نص الرسالة بصيغة صاحبها: «مديرة المشروع» إن كانت المديرة امرأة. */
class RoleTitles
{
    public static function fit(string $text, ?User $manager, ?User $owner = null): string
    {
        $holders = ['manager' => $manager, 'owner' => $owner, 'ceo' => self::ceo($text)];
        $women = array_filter($holders, fn (?User $holder): bool => $holder?->look() === 'f');

        return strtr($text, array_column(array_intersect_key(__('portal.mail.titles'), $women), 'f', 'm'));
    }

    /** ما سُجل باسم شخص يبقى بصيغته هو، وإن انتقل دوره إلى غيره بعد ذلك. */
    public static function acted(string $text, ?string $role, ?User $by): string
    {
        $title = __('portal.mail.titles')[['pm' => 'manager', 'ceo' => 'ceo'][$role] ?? ''] ?? null;

        return $title !== null && $by?->look() === 'f' ? str_replace($title['m'], $title['f'], $text) : $text;
    }

    /** لا يُسأل عن صاحب المنصب إلا إن ذُكر في النص. */
    private static function ceo(string $text): ?User
    {
        if (! str_contains($text, __('portal.mail.titles.ceo.m'))) {
            return null;
        }

        return RoleHolders::granted(PortalSystem::Management, 'ceo')->first() ?? RoleHolders::invited(PortalSystem::Management, 'ceo')->first();
    }
}
