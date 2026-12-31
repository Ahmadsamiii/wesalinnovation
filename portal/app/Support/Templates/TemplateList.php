<?php

namespace App\Support\Templates;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Models\MessageText;
use App\Models\User;
use Illuminate\Support\Arr;

/** قائمة قوالب القناة بحسب البحث والتصفية، مرتبة في أنظمتها. */
final class TemplateList
{
    /** ما يظهر من كل نظام قبل فتح بقيته. */
    public const FIRST = 6;

    /** ترتيب الأنظمة. وما يُبنى بعدها ينضم في آخرها. */
    private const ORDER = ['account', 'projects', 'legal', 'finance'];

    /**
     * @return array{groups: list<array{system: string, title: string, icon: string, count: int, rows: list<array<string, mixed>>}>, found: int, elsewhere: int, audiences: list<string>, states: array<string, int>}
     */
    public static function of(User $user, MessageChannel $channel, TemplateFilter $filter): array
    {
        $rows = EditorView::rows($user, $channel);
        $named = $filter->q === '' ? $rows : self::search($user, $channel, $rows, $filter->q);
        $found = array_values(array_filter($named, fn (array $row): bool => ($filter->who === '' || in_array($filter->who, $row['audiences'], true))
            && ($filter->state === '' || self::isIn($row, $filter->state))));

        return [
            'groups' => self::groups($found, $filter), 'found' => count($found), 'elsewhere' => count($named) - count($found),
            'audiences' => array_values(array_intersect(['clients', 'staff', 'managers', 'specialists', 'providers'], array_merge(...array_column($rows, 'audiences')))),
            'states' => array_filter(array_combine(TemplateFilter::STATES, array_map(
                fn (string $state): int => count(array_filter($rows, fn (array $row): bool => self::isIn($row, $state))), TemplateFilter::STATES))),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function isIn(array $row, string $state): bool
    {
        return $state === 'off' ? ! $row['on'] : $row['state'] === $state;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{system: string, title: string, icon: string, count: int, rows: list<array<string, mixed>>}>
     */
    private static function groups(array $rows, TemplateFilter $filter): array
    {
        $groups = collect($rows)->groupBy('system')->sortBy(fn ($group, string $system): int|false => array_search($system, [...self::ORDER, $system], true));

        return $groups->map(fn ($group, string $system): array => [
            'system' => $system, 'title' => $system === 'account' ? __('message_templates.systems.account') : __('portal.system.'.$system.'.name'),
            'icon' => $system === 'account' ? 'user' : 'system-'.$system, 'count' => $group->count(),
            'rows' => $group->take($filter->isActive() || $filter->system === $system ? $group->count() : self::FIRST)->all(),
        ])->values()->all();
    }

    /**
     * البحث في الاسم ووقت الإرسال والمستلم، وفي النص بلغة الصفحة كما يظهر في المحرر.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function search(User $user, MessageChannel $channel, array $rows, string $words): array
    {
        $texts = self::texts($user, $channel);
        $words = self::plain($words);

        return array_values(array_filter($rows, function (array $row) use ($texts, $words, $channel): bool {
            $all = [$row['name'], $row['when'], $row['recipient']];

            foreach ([MessageVariant::of(app()->getLocale(), 'm'), MessageVariant::of(app()->getLocale(), 'f')] as $variant) {
                $ref = new MessageRef($channel, $row['key'], $variant);
                $all[] = FormInput::shown($ref, ($texts[$row['key'].$variant->value] ?? []) + Catalog::original($ref));
            }

            return str_contains(self::plain(implode("\n", array_filter(Arr::flatten($all), is_string(...)))), $words);
        }));
    }

    /**
     * النصوص المعدّلة وحدها، ومسودة المستخدم قبل المنشور.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function texts(User $user, MessageChannel $channel): array
    {
        return Drafts::all($user, $channel)->mapWithKeys(fn (array $item): array => [$item['ref']->template.$item['ref']->variant->value => $item['content']])->all()
            + MessageText::where('channel', $channel)->whereNotNull('content')->get()->mapWithKeys(fn (MessageText $row): array => [$row->template.$row->variant->value => $row->content])->all();
    }

    /** الهمزات والتاء المربوطة والتشكيل وحالة الحرف لا تمنع النتيجة. */
    private static function plain(string $text): string
    {
        $text = (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}*{}]/u', '', mb_strtolower($text));

        return strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', '’' => "'"]);
    }
}
