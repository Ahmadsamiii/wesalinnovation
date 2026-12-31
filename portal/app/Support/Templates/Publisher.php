<?php

namespace App\Support\Templates;

use App\Enums\AuditAction;
use App\Enums\MessageChannel;
use App\Models\MessageChange;
use App\Models\MessageDraft;
use App\Models\MessageText;
use App\Models\User;
use App\Support\Audit;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** ما يغيّر النص الذي يصل: النشر، واستعادة الأصل، واستعادة نص سابق. كل منها يُنفذ كاملًا أو لا يُنفذ منه شيء. */
final class Publisher
{
    /** خيارات إرسال لا نص، فلا تعود مع استعادة النص الأصلي. */
    private const OPTIONS = ['cc', 'bcc', 'copy'];

    /** نشران في اللحظة نفسها يوقف MariaDB أحدهما، فيُعاد ويجد ما نُشر قبله. */
    public const ATTEMPTS = 3;

    /**
     * نشر مسودات المستخدم في القناة كلها، أو في قالب واحد.
     *
     * @return int عدد الحقول التي تغيّرت
     *
     * @throws PublishRefused إن كان في مسودة خطأ، أو نُشر غيرها منذ فُتحت
     */
    public static function publish(User $user, MessageChannel $channel, ?string $template = null): int
    {
        $items = Drafts::all($user, $channel, $template);
        $problems = $items->map(fn (array $item): array => ['ref' => $item['ref'], 'errors' => MessageCheck::errors($item['ref'], $item['content'])])
            ->filter(fn (array $problem): bool => $problem['errors'] !== [])->values()->all();

        if ($problems !== []) {
            throw new PublishRefused(__('message_templates.errors.check'), $problems);
        }

        self::apply($user, AuditAction::MessagesPublished, function () use ($user, $items): array {
            // ما نشره طلبه السابق، كضغطتين على زر النشر، لا يُنشر ثانية ولا يُعد تعارضًا.
            $left = MessageDraft::whereKey($items->pluck('draft.id'))->lockForUpdate()->pluck('id');
            $items = $items->whereIn('draft.id', $left);
            self::refuseStale($items->pluck('draft'));
            $items->each(function (array $item) use ($user): void {
                self::write($user, $item['ref'], $item['content'], 'publish');
                // بالرقم لا بالكائن: إعادة المحاولة بعد تزاحم تحذفها من جديد.
                MessageDraft::whereKey($item['draft']->id)->delete();
            });

            return $items->pluck('ref')->all();
        }, $items->pluck('draft'));

        return $items->sum(fn (array $item): int => count($item['changed']));
    }

    /**
     * القناة كلها، أو قالب واحد، تعود إلى النص الأصلي فورًا. وتُحذف مسودات المستخدم فيها.
     *
     * @return int عدد القوالب التي عادت
     */
    public static function restore(User $user, MessageChannel $channel, ?string $template = null): int
    {
        $refs = self::apply($user, AuditAction::MessagesRestored, function () use ($user, $channel, $template): array {
            $edited = MessageText::where('channel', $channel)->whereNotNull('content')
                ->when($template !== null, fn (Builder $query) => $query->where('template', $template))->get()
                ->filter(fn (MessageText $text): bool => array_diff_key($text->content, array_flip(self::OPTIONS)) !== []);

            foreach ($edited as $text) {
                self::write($user, $text->ref(), array_intersect_key($text->content, array_flip(self::OPTIONS)), 'restore');
            }

            Drafts::discard($user, $channel, $template);

            return $edited->map(fn (MessageText $text): MessageRef => $text->ref())->all();
        });

        return count(array_unique(array_map(fn (MessageRef $ref): string => $ref->template, $refs)));
    }

    /**
     * يعود النص إلى ما كان عليه قبل هذا التعديل، ويُنشر فورًا.
     *
     * @throws PublishRefused إن لم يعد ذلك النص صالحًا
     */
    public static function revert(User $user, MessageChange $change): bool
    {
        $ref = $change->ref();
        $content = $change->before ?? [];
        $errors = Catalog::knows($ref) ? MessageCheck::errors($ref, $content) : [];

        if (! $change->hasText() || ! Catalog::knows($ref) || $errors !== []) {
            throw new PublishRefused(__('message_templates.errors.check'), $errors === [] ? [] : [['ref' => $ref, 'errors' => $errors]]);
        }

        return self::apply($user, AuditAction::MessagesRestored, function () use ($user, $ref, $content): array {
            if (Drafts::changed($content, Drafts::published($ref)?->content ?? []) === []) {
                return [];
            }

            self::write($user, $ref, $content, 'revert');

            return [$ref];
        }) !== [];
    }

    /**
     * @param  Closure(): array<array-key, MessageRef>  $work
     * @param  Collection<int, MessageDraft>|null  $drafts
     * @return array<array-key, MessageRef>
     */
    private static function apply(User $user, AuditAction $action, Closure $work, ?Collection $drafts = null): array
    {
        try {
            $refs = DB::transaction(function () use ($user, $action, $work): array {
                $refs = $work();

                foreach (collect($refs)->groupBy(fn (MessageRef $ref): string => $ref->template) as $template => $group) {
                    // السجل بلا نص ولا عناوين: تفصيلها في سجل تعديلات القوالب.
                    Audit::record($action, $user, meta: [
                        'channel' => $group[0]->channel->value, 'template' => $template, 'variants' => $group->map(fn (MessageRef $ref): string => $ref->variant->value)->all(),
                    ]);
                }

                return $refs;
            }, self::ATTEMPTS);
        } catch (PublishRefused|UniqueConstraintViolationException $refused) {
            // عُرض عليه المنشور مع الرسالة، فنشره التالي عن علم.
            $drafts?->each(fn (MessageDraft $draft) => MessageDraft::whereKey($draft->id)->update(['base_version' => Drafts::published($draft->ref())?->version ?? 0]));

            throw $refused instanceof PublishRefused ? $refused : self::conflict([]);
        } finally {
            Overrides::forget();
        }

        return $refs;
    }

    /**
     * @param  Collection<int, MessageDraft>  $drafts
     */
    private static function refuseStale(Collection $drafts): void
    {
        $stale = $drafts->filter(fn (MessageDraft $draft): bool => (MessageText::at($draft->ref())->lockForUpdate()->first()?->version ?? 0) > $draft->base_version);

        if ($stale->isNotEmpty()) {
            throw self::conflict($stale->map(fn (MessageDraft $draft): array => ['ref' => $draft->ref(), 'errors' => []])->values()->all());
        }
    }

    /**
     * @param  list<array{ref: MessageRef, errors: array<string, string>}>  $problems
     */
    private static function conflict(array $problems): PublishRefused
    {
        return new PublishRefused(__('message_templates.errors.conflict'), $problems);
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private static function write(User $user, MessageRef $ref, array $content, string $action): void
    {
        $row = MessageText::at($ref)->lockForUpdate()->first();
        $before = $row?->content;
        $values = ['content' => $content ?: null, 'version' => ($row?->version ?? 0) + 1, 'updated_by' => $user->id];

        // إدراج لا تحديث: من سبقه غيره إلى أول نشر يوقفه القيد الفريد.
        $row === null ? MessageText::create($ref->toArray() + $values) : $row->update($values);
        MessageChange::create($ref->toArray() + ['action' => $action, 'before' => $before, 'after' => $values['content'], 'version' => $values['version'], 'user_id' => $user->id]);
    }
}
