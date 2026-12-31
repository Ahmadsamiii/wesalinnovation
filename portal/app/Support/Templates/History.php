<?php

namespace App\Support\Templates;

use App\Enums\MessageChannel;
use App\Models\MessageChange;
use App\Models\MessageSwitch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/** سجل تعديلات القوالب: كل نشر واستعادة وإيقاف وتشغيل، ومن نفّذه ومتى. */
final class History
{
    private const PER_PAGE = 25;

    /**
     * @param  string|null  $template  قالب، أو Catalog::GENERAL، أو الكل
     * @return LengthAwarePaginator<int, array{change: MessageChange, name: string, action: string, variant: string, canRevert: bool, fields: list<array{label: string, before: mixed, after: mixed}>}>
     */
    public static function page(MessageChannel $channel, ?string $template = null, ?int $userId = null): LengthAwarePaginator
    {
        return MessageChange::with('user')->where('channel', $channel)
            ->when($template !== null, fn (Builder $query) => $query->where('template', $template))
            ->when($userId !== null, fn (Builder $query) => $query->where('user_id', $userId))
            ->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString()->through(self::row(...));
    }

    /**
     * من له تعديل في القناة، لمرشح «من عدّل».
     *
     * @return array<int, string>
     */
    public static function people(MessageChannel $channel): array
    {
        return User::whereIn('id', MessageChange::where('channel', $channel)->distinct()->pluck('user_id'))->get()->mapWithKeys(fn (User $user): array => [$user->id => $user->displayName()])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(MessageChange $change): array
    {
        $ref = $change->ref();
        // قالب أُزيل من الفهرس يبقى سطره في السجل بلا نص يُستعاد.
        $isKnown = Catalog::has($ref->channel, $ref->template);

        return [
            'change' => $change, 'name' => match (true) {
                $change->template === MessageSwitch::EVERY => __('message_templates.every'),
                $isKnown => Catalog::about($ref->template)['name'],
                default => $change->template,
            },
            'action' => __('message_templates.actions.'.$change->action), 'variant' => __('message_templates.variants.'.$ref->variant->value),
            'canRevert' => $change->hasText() && $isKnown, 'fields' => $change->hasText() && $isKnown ? self::fields($ref, $change) : [],
        ];
    }

    /**
     * @return list<array{label: string, before: mixed, after: mixed}>
     */
    private static function fields(MessageRef $ref, MessageChange $change): array
    {
        $original = Catalog::original($ref);
        [$before, $after] = array_map(fn (?array $content): array => FormInput::shown($ref, ($content ?? []) + $original), [$change->before, $change->after]);

        return array_map(fn (string $field): array => ['label' => __('message_templates.fields.'.$field), 'before' => $before[$field], 'after' => $after[$field]], Drafts::changed($before, $after));
    }
}
