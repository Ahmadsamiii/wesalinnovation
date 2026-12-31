<?php

namespace App\Support\Templates;

use App\Enums\MessageChannel;
use App\Models\MessageChange;
use App\Models\MessageDraft;
use App\Models\MessageText;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** مسودات كل مدير نظام: تُحفظ أثناء الكتابة ولا تصل إلى أحد قبل نشرها. */
final class Drafts
{
    public static function of(User $user, MessageRef $ref): ?MessageDraft
    {
        return MessageDraft::at($ref)->where('user_id', $user->id)->first();
    }

    /**
     * مسوداته في القناة كلها، أو في قالب واحد، ونص كل منها فوق المنشور الآن. ما صار مطابقًا للمنشور لا ينتظر نشرًا.
     *
     * @return Collection<int, array{draft: MessageDraft, ref: MessageRef, content: array<string, mixed>, changed: list<string>}>
     */
    public static function all(User $user, MessageChannel $channel, ?string $template = null): Collection
    {
        $key = fn (MessageRef $ref): string => implode('|', $ref->toArray());
        $published = MessageText::where('channel', $channel)->when($template !== null, fn (Builder $query) => $query->where('template', $template))
            ->get()->mapWithKeys(fn (MessageText $text): array => [$key($text->ref()) => $text->content ?? []]);

        return self::query($user, $channel, $template)->orderBy('id')->get()->toBase()
            ->filter(fn (MessageDraft $draft): bool => Catalog::knows($draft->ref()))
            ->map(function (MessageDraft $draft) use ($published, $key): array {
                $live = $published[$key($draft->ref())] ?? [];
                $content = self::over($live, $draft->content);

                return ['draft' => $draft, 'ref' => $draft->ref(), 'content' => $content, 'changed' => self::changed($content, $live)];
            })->filter(fn (array $item): bool => $item['changed'] !== [])->values();
    }

    /**
     * حفظ ما كُتب. في المسودة ما غيّره صاحبها وحده، فما نشره غيره في بقية الحقول يبقى.
     * الحقل الغائب يبقى كما كان، والحقل بقيمة null يعود إلى أصله. وما طابق المنشور لا تبقى له مسودة.
     *
     * @param  array<string, mixed>  $input  اسم الحقل وقيمته كما في المحرر
     * @param  int  $seen  رقم النسخة المنشورة حين فُتحت الصفحة، من EditorView::of
     */
    public static function save(User $user, MessageRef $ref, array $input, int $seen): ?MessageDraft
    {
        $shown = self::version($ref, $seen);
        $typed = FormInput::merge($ref, $input, $shown);
        $fields = array_keys(array_intersect_key(Catalog::fields($ref), $input));
        $changes = array_diff_key(self::of($user, $ref)?->content ?? [], array_flip($fields));

        foreach (array_intersect($fields, self::changed($typed, $shown)) as $field) {
            $changes[$field] = $typed[$field] ?? null;
        }

        return self::keep($user, $ref, $changes, $seen);
    }

    /** نسخ التعديل إلى الصيغة الأخرى من اللغة نفسها. ما لم يُعدَّل فيها يبقى على نصه. */
    public static function copy(User $user, MessageRef $from): ?MessageDraft
    {
        $edited = self::of($user, $from)?->content ?? self::published($from)?->content ?? [];
        $to = $from->with($from->variant->other());
        $changes = array_intersect_key($edited, Catalog::fields($to)) + (self::of($user, $to)?->content ?? []);

        return self::keep($user, $to, $changes, self::published($to)?->version ?? 0);
    }

    /** @return int عدد ما حُذف */
    public static function discard(User $user, MessageChannel $channel, ?string $template = null): int
    {
        return self::query($user, $channel, $template)->delete();
    }

    /**
     * ما بانتظار النشر حقلًا حقلًا، لشريط النشر ونافذة تأكيده.
     *
     * @return list<array{ref: MessageRef, name: string, field: string, label: string, variant: string, error: ?string}>
     */
    public static function pending(User $user, MessageChannel $channel, ?string $template = null): array
    {
        return self::all($user, $channel, $template)->flatMap(function (array $item): array {
            $ref = $item['ref'];
            $errors = MessageCheck::errors($ref, $item['content']);

            return array_map(fn (string $field): array => [
                'ref' => $ref, 'name' => Catalog::about($ref->template)['name'], 'field' => $field, 'label' => __('message_templates.fields.'.$field),
                'variant' => __('message_templates.variants.'.$ref->variant->value), 'error' => $errors[$field] ?? null,
            ], $item['changed']);
        })->all();
    }

    /**
     * المنشور وفوقه ما غيّرته المسودة. الحقل null فيها عاد إلى أصله.
     *
     * @param  array<string, mixed>  $published
     * @param  array<string, mixed>|null  $changes
     * @return array<string, mixed>
     */
    public static function over(array $published, ?array $changes): array
    {
        return array_filter(array_replace($published, $changes ?? []), fn (mixed $value): bool => $value !== null);
    }

    /**
     * الحقول المختلفة بين نصين.
     *
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $two
     * @return list<string>
     */
    public static function changed(array $one, array $two): array
    {
        return array_values(array_filter(array_keys($one + $two), fn (string $field): bool => ($one[$field] ?? null) !== ($two[$field] ?? null)));
    }

    /** من الجدول مباشرة لا مما قُرئ في أول الطلب. */
    public static function published(MessageRef $ref): ?MessageText
    {
        return MessageText::at($ref)->first();
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private static function keep(User $user, MessageRef $ref, array $changes, int $seen): ?MessageDraft
    {
        $published = self::published($ref);
        $draft = self::of($user, $ref);
        $live = $published?->content ?? [];

        if (self::changed(self::over($live, $changes), $live) === []) {
            $draft?->delete();

            return null;
        }

        // فتح الصفحة لا يرفع رقم المسودة: يبقى التنبيه حتى يُرفض نشرها مرة ويُعرض ما نشره غيره.
        $base = $draft->base_version ?? min($seen, $published?->version ?? 0);

        return MessageDraft::updateOrCreate(['user_id' => $user->id] + $ref->toArray(), ['content' => $changes, 'base_version' => $base]);
    }

    /**
     * النص المنشور في النسخة التي عرضتها الصفحة.
     *
     * @return array<string, mixed>
     */
    private static function version(MessageRef $ref, int $seen): array
    {
        $published = self::published($ref);

        return $seen >= ($published?->version ?? 0) ? $published?->content ?? [] : MessageChange::at($ref)->where('version', $seen)->first()?->after ?? [];
    }

    /**
     * @return Builder<MessageDraft>
     */
    private static function query(User $user, MessageChannel $channel, ?string $template): Builder
    {
        return MessageDraft::where(['user_id' => $user->id, 'channel' => $channel])->when($template !== null, fn (Builder $query) => $query->where('template', $template));
    }
}
