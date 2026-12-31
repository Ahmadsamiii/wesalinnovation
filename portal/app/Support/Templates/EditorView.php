<?php

namespace App\Support\Templates;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Models\MessageText;
use App\Models\User;

/** بيانات شاشات القوالب: القائمة، ومحرر نسخة واحدة. النصوص فيها كما تُكتب في المحرر. */
final class EditorView
{
    /**
     * @return array{ref: MessageRef, about: array<string, mixed>, on: bool, version: int, stale: bool, fields: array<string, array<string, mixed>>, variables: array<string, string>, variants: array<string, ?string>}
     */
    public static function of(User $user, MessageRef $ref): array
    {
        $published = Drafts::published($ref);
        $draft = Drafts::of($user, $ref);

        return [
            'ref' => $ref, 'about' => Catalog::about($ref->template), 'on' => Switches::sends($ref->channel, $ref->template),
            // يُعاد مع كل حفظ، ليُعرف إن نُشر غيره أثناء الكتابة.
            'version' => $published?->version ?? 0,
            'stale' => $draft !== null && $draft->base_version < ($published?->version ?? 0),
            'fields' => self::fields($ref, $published?->content ?? [], Drafts::over($published?->content ?? [], $draft?->content)), 'variables' => Catalog::variables($ref), 'variants' => self::variants($user, $ref),
        ];
    }

    /**
     * قوالب القناة وحال كل منها.
     *
     * @return list<array{key: string, name: string, when: string, system: ?string, to: ?string, recipient: ?string, audiences: list<string>, locked: bool, on: bool, state: 'draft'|'edited'|null}>
     */
    public static function rows(User $user, MessageChannel $channel): array
    {
        $states = self::states($user, $channel);

        return array_map(fn (string $template): array => Catalog::about($template) + [
            // المفتاح الرئيسي يظهر وحده، فلا يُخفي مفتاح كل قالب.
            'on' => Catalog::isLocked($template) || Overrides::isOn($channel, $template), 'state' => $states[$template] ?? null,
        ], Catalog::keys($channel));
    }

    /** حال القالب العام في القائمة. */
    public static function general(User $user): ?string
    {
        return self::states($user, MessageChannel::Mail)[Catalog::GENERAL] ?? null;
    }

    /**
     * @param  array<string, mixed>  $published
     * @param  array<string, mixed>  $content
     * @return array<string, array{label: string, type: string, max: int, required: bool, value: mixed, original: mixed, published: mixed, isDraft: bool, isEdited: bool, error: ?string}>
     */
    private static function fields(MessageRef $ref, array $published, array $content): array
    {
        $original = Catalog::original($ref);
        [$originals, $live, $values] = array_map(fn (array $texts): array => FormInput::shown($ref, $texts), [$original, $published + $original, $content + $original]);
        $errors = MessageCheck::errors($ref, $content);
        $changed = Drafts::changed($content, $published);

        return array_map(fn (Field $field): array => [
            'label' => __('message_templates.fields.'.$field->name), 'type' => $field->type, 'max' => $field->max, 'required' => $field->required,
            'value' => $values[$field->name], 'original' => $originals[$field->name], 'published' => $live[$field->name],
            'isDraft' => in_array($field->name, $changed, true), 'isEdited' => array_key_exists($field->name, $content), 'error' => $errors[$field->name] ?? null,
        ], Catalog::fields($ref));
    }

    /**
     * حال كل نسخة من القالب.
     *
     * @return array<string, ?string>
     */
    private static function variants(User $user, MessageRef $ref): array
    {
        $drafts = Drafts::all($user, $ref->channel, $ref->template)->map(fn (array $item): string => $item['ref']->variant->value)->all();
        $edited = MessageText::where(['channel' => $ref->channel, 'template' => $ref->template])->whereNotNull('content')->get()->map(fn (MessageText $text): string => $text->variant->value)->all();
        $known = array_values(array_filter(MessageVariant::cases(), fn (MessageVariant $variant): bool => Catalog::knows($ref->with($variant))));
        $names = array_map(fn (MessageVariant $variant): string => $variant->value, $known);

        return array_combine($names, array_map(fn (string $name): ?string => self::state(in_array($name, $drafts, true), in_array($name, $edited, true)), $names));
    }

    /**
     * @return array<string, string>
     */
    private static function states(User $user, MessageChannel $channel): array
    {
        $drafts = Drafts::all($user, $channel)->mapWithKeys(fn (array $item): array => [$item['ref']->template => self::state(true, false)]);
        $edited = MessageText::where('channel', $channel)->whereNotNull('content')->get()->mapWithKeys(fn (MessageText $text): array => [$text->template => self::state(false, true)]);

        return $drafts->all() + $edited->all();
    }

    private static function state(bool $hasDraft, bool $isEdited): ?string
    {
        return $hasDraft ? 'draft' : ($isEdited ? 'edited' : null);
    }
}
