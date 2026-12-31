<?php

namespace App\Support;

use App\Models\User;

/** الجولة التعريفية: جولة للصفحة الرئيسية، وجولة لكل صفة في المشروع. تظهر مرة، وتُعاد من قائمة الحساب. */
class Tour
{
    public const NAMES = ['home', 'manager', 'owner', 'viewer'];

    /** الجولات مكتوبة لموظفي وصال وللعملاء، فلا تُعرض لمقدم الخدمة ولا زر إعادتها. */
    public static function offered(User $user): bool
    {
        return ! $user->isProvider();
    }

    /** تُعرض وحدها أول مرة، ومن طلب إعادتها من صفحة أخرى يصل بهذا الوسيط. */
    public static function starts(User $user, string $name): bool
    {
        return request()->boolean('tour') || ! in_array($name, $user->tours ?? [], true);
    }

    public static function finish(User $user, string $name): void
    {
        $user->forceFill(['tours' => array_values(array_unique([...$user->tours ?? [], $name]))])->save();
    }

    /** الصفحة التي تبدأ منها الجولة لهذا المستخدم. */
    public static function url(User $user): string
    {
        $only = SideNav::onlyProject($user);

        return $only === null ? route('home', ['tour' => 1]) : route('projects.show', [$only, 'tour' => 1]);
    }

    /** @return list<array{target: ?string, title: string, body: string}> */
    public static function steps(string $name): array
    {
        return array_map(fn (array $step): array => ['target' => $step[0], 'title' => $step[1], 'body' => $step[2]], __('guide.tour.'.$name));
    }
}
