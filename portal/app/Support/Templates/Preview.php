<?php

namespace App\Support\Templates;

use App\Enums\MessageChannel;
use App\Models\User;
use App\Support\Notices\Notices;
use Closure;
use Illuminate\Support\Traits\Localizable;

/** الرسالة كما تصل ببيانات مخترعة: نص المسودة إن وُجدت، وإلا المنشور، وإلا الأصل. لا تُرسل شيئًا. */
final class Preview
{
    use Localizable;

    /** رسالة يُعاين بها القالب العام. */
    private const GENERAL = 'contract.ceo_approval';

    /**
     * @return array{subject: string, html: string, text: string, sender: string, to: string, cc: list<string>, bcc: list<string>}
     */
    public static function mail(User $user, MessageRef $ref): array
    {
        $template = $ref->template === Catalog::GENERAL ? self::GENERAL : $ref->template;
        $contents = self::contents($user);
        $own = $contents(new MessageRef(MessageChannel::Mail, $template));
        $general = $contents(new MessageRef(MessageChannel::Mail, Catalog::GENERAL));

        return self::build($user, new MessageRef(MessageChannel::Mail, $template, $ref->variant), function ($mail) use ($template, $own, $general): array {
            $content = $mail->content();

            return [
                'subject' => $mail->envelope()->subject,
                'html' => $mail->locale(app()->getLocale())->render(),
                'text' => view($content->text, $content->with)->render(),
                'sender' => MessageScope::current()->sender(),
                'to' => $mail->recipient->displayName(),
                'cc' => $mail->copied() && ! Catalog::isLocked($template) ? array_values(array_unique([...$general['copy'] ?? GeneralTemplate::copies(), ...$own['cc'] ?? []])) : [],
                'bcc' => $own['bcc'] ?? [],
            ];
        });
    }

    /**
     * @return array{title: string, place: ?string, action: string, kind: string}
     */
    public static function notice(User $user, MessageRef $ref): array
    {
        return self::build($user, $ref, fn ($mail): array => array_intersect_key(Notices::text($mail), array_flip(['title', 'place', 'action', 'kind'])));
    }

    /**
     * الرسالة النصية وWhatsApp. الكلمة المهمة تبقى بين نجمتين، كما يقرؤها WhatsApp.
     *
     * @return array<string, string>
     */
    public static function short(User $user, MessageRef $ref): array
    {
        return (new self)->withLocale($ref->variant->locale(), function () use ($user, $ref): array {
            $samples = Samples::values($ref->variant->look());

            return array_map(fn (string $text): string => Wording::fill($text, fn (string $name): string => $samples[$name] ?? ''), self::contents($user)($ref));
        });
    }

    private static function build(User $user, MessageRef $ref, Closure $build): mixed
    {
        return (new self)->withLocale($ref->variant->locale(), function () use ($user, $ref, $build): mixed {
            $mail = Samples::mail($ref->template, $ref->variant->look());

            return MessageScope::preview($mail, $ref->channel, self::contents($user), fn (): mixed => $build($mail));
        });
    }

    /**
     * نص كل قالب كاملًا، فتُملأ متغيراته من بيانات المعاينة. والقالب العام يبقى على أصله إن لم يُعدّل.
     *
     * @return Closure(MessageRef): array<string, mixed>
     */
    private static function contents(User $user): Closure
    {
        $read = [];

        // تُطلب مع كل سطر في الرسالة، وتُقرأ مرة لكل نسخة.
        return function (MessageRef $ref) use ($user, &$read): array {
            return $read[implode('|', $ref->toArray())] ??= Drafts::over(Overrides::of($ref), Drafts::of($user, $ref)?->content)
                + ($ref->template === Catalog::GENERAL ? [] : Catalog::original($ref));
        };
    }
}
