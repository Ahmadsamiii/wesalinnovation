<?php

namespace App\Support\Templates;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Models\User;
use App\Support\Riyal;
use Illuminate\Support\HtmlString;

/** ما تعرضه صفحة الرسالة الواحدة: نسختها، وخيارات إرسالها، ومعاينتها، وما بانتظار النشر منها. */
final class EditorPage
{
    /** إشعار يظهر تحت المعاين، كما في القائمة. */
    private const NEIGHBOURS = ['meeting.manager_booked', 'project.comment'];

    /**
     * @return array<string, mixed>
     */
    public static function of(User $user, MessageRef $ref): array
    {
        $view = EditorView::of($user, $ref);
        $every = $ref->with(MessageVariant::All);
        $options = Catalog::knows($every) ? EditorView::of($user, $every) : null;
        $scoped = fn (string $scope, array $fields): array => array_map(fn (array $field): array => ['scope' => $scope] + $field, $fields);

        return [
            'user' => $user, 'ref' => $ref, 'about' => $view['about'], 'variables' => $view['variables'], 'variants' => array_diff_key($view['variants'], ['all' => null]),
            'isGeneral' => $ref->template === Catalog::GENERAL, 'on' => $view['on'], 'isChannelOn' => Switches::isChannelOn($ref->channel),
            'seen' => ['fields' => $view['version'], 'options' => $options['version'] ?? 0], 'isStale' => $view['stale'] || ($options['stale'] ?? false),
            'fields' => $scoped('fields', $view['fields']) + $scoped('options', $options['fields'] ?? []),
            'pending' => Drafts::pending($user, $ref->channel, $ref->template), 'sample' => self::sample($user, $ref),
            // ما يُضاف إليه «نسخة إلى» في هذا القالب.
            'copies' => $ref->channel === MessageChannel::Mail && $options !== null ? implode(', ', GeneralTemplate::copies()) : '',
        ];
    }

    /** النسخة التي تُفتح أولًا: بلغة الصفحة وبصيغة من فتحها. */
    public static function first(User $user, MessageChannel $channel, string $template): MessageRef
    {
        return new MessageRef($channel, $template, MessageVariant::of(app()->getLocale(), $user->look()));
    }

    /** عنوان الصفحة. وما لا نسخة له، كعناوين النسخة، يظهر مع كل نسخة. */
    public static function url(MessageRef $ref): string
    {
        $variant = $ref->variant === MessageVariant::All ? null : $ref->variant;

        return $ref->template === Catalog::GENERAL ? route('templates.general', $variant) : route('templates.show', array_filter([$ref->channel, $ref->template, $variant]));
    }

    /**
     * عدد أحرف الرسالة النصية وما تُحسب به: 70 حرفًا للرسالة بالعربية و160 بالإنجليزية، وأقل منها إن قُسمت.
     *
     * @return array{int, int}
     */
    public static function size(string $text): array
    {
        [$one, $part] = preg_match('/[^\x00-\x7F]/', $text) === 1 ? [70, 67] : [160, 153];
        $size = mb_strlen($text);

        return [$size, $size <= $one ? 1 : (int) ceil($size / $part)];
    }

    /** نص الجوال: الكلمة بين نجمتين بخط غامق، والعملة بالحروف لأن الرسالة بلا صور. يُهرَّب النص كله أولًا. */
    public static function phone(string $text): HtmlString
    {
        return new HtmlString(Wording::bold(e(Riyal::words($text))));
    }

    /**
     * @return array<string, mixed>
     */
    private static function sample(User $user, MessageRef $ref): array
    {
        return match ($ref->channel) {
            MessageChannel::Mail => Preview::mail($user, $ref),
            MessageChannel::Notice => ['notices' => array_map(
                fn (string $template): array => Preview::notice($user, new MessageRef($ref->channel, $template, $ref->variant)),
                [$ref->template, self::NEIGHBOURS[$ref->template === self::NEIGHBOURS[0] ? 1 : 0]],
            )],
            default => Preview::short($user, $ref),
        };
    }
}
