<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\ContractNote;
use App\Models\ContractVersion;
use App\Models\User;
use App\Support\Roles\RoleTitles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** الملاحظات على نص العقد: من يراها، ومواضعها، وما يتغير منها حين يتغير النص. */
class Notes
{
    private const MAX_SEGMENTS = 60;

    /** ملاحظات هذا المستخدم التي لم يرسلها بعد. */
    public static function unsent(Contract $contract, User $user): HasMany
    {
        return $contract->notes()->where('author_id', $user->id)->whereNull('sent_at')->whereNull('resolved_at');
    }

    /** ملاحظات مرسلة تنتظر معالجتها. */
    public static function open(Contract $contract): HasMany
    {
        return $contract->notes()->whereNotNull('sent_at')->whereNull('resolved_at');
    }

    /**
     * ما يراه هذا المستخدم على هذه النسخة. ما لم يُرسل يراه كاتبه وحده، والعميل لا تصله ملاحظات الشركة أصلًا.
     *
     * @return Collection<int, ContractNote>
     */
    public static function visible(ContractVersion $version, User $user, bool $internal): Collection
    {
        return ContractNote::where('contract_version_id', $version->id)
            ->where(fn (Builder $query) => $query->whereNotNull('sent_at')->orWhere('author_id', $user->id))
            ->when(! $internal, fn (Builder $query) => $query->where('author_role', 'client'))
            ->with(['author', 'contract'])->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, ContractNote>  $notes
     * @return list<array<string, mixed>>
     */
    public static function present(Collection $notes, User $user): array
    {
        return $notes->map(fn (ContractNote $note): array => [
            'id' => $note->id, 'kind' => $note->kind, 'segments' => self::quoted($note), 'body' => $note->body,
            'mine' => $note->author_id === $user->id, 'sent' => $note->sent_at !== null, 'resolved' => $note->resolution,
            'author' => ['name' => $note->author->displayName(), 'title' => RoleTitles::acted(__('contracts.server.roles.'.$note->author_role), $note->author_role, $note->author)],
            'internal' => $note->author_role !== 'client',
        ])->values()->all();
    }

    /**
     * النص المقتبس كما يظهر في العقد. وما يُحفظ منه يبقى كما هو ليُعاد ربطه بموضعه.
     *
     * @return list<array{u: string, a: int, b: int, q: string}>
     */
    private static function quoted(ContractNote $note): array
    {
        return array_map(
            fn (array $segment): array => array_replace($segment, ['q' => Blanks::say($segment['q'], $note->contract->locale ?? 'ar', $segment['u'])]),
            $note->segments,
        );
    }

    /**
     * المواضع المطلوبة بعد التحقق منها على النص المحفوظ. نص الملاحظة يُؤخذ منه لا من المتصفح.
     *
     * @param  array<string, mixed>  $document
     * @param  array<int, mixed>  $asked
     * @return list<array{u: string, a: int, b: int, q: string}>
     */
    public static function segments(array $document, array $asked): array
    {
        $segments = [];

        foreach (array_slice($asked, 0, self::MAX_SEGMENTS) as $segment) {
            [$unit, $a, $b] = [$segment['u'] ?? null, $segment['a'] ?? null, $segment['b'] ?? null];
            $text = is_string($unit) ? Document::unit($document, $unit) : null;

            if ($text === null || ! is_int($a) || ! is_int($b) || $a < 0 || $b <= $a || $b > mb_strlen($text)) {
                throw new ContractRefused('segment');
            }

            $segments[] = ['u' => $unit, 'a' => $a, 'b' => $b, 'q' => mb_substr($text, $a, $b - $a)];
        }

        return $segments === [] ? throw new ContractRefused('segment') : $segments;
    }

    /** يطبق التعديل المقترح في النص، ثم يعيد ربط بقية الملاحظات. */
    public static function apply(ContractNote $note, ContractVersion $version, User $by): void
    {
        $segment = $note->segments[0];
        $text = Document::unit($version->document, $segment['u']);

        if ($note->kind !== 'edit' || count($note->segments) !== 1 || $text === null || $segment['b'] === 0 || self::isLocked($version->document, $segment['u'])) {
            throw new ContractRefused('cannot_apply');
        }

        $before = $version->document;
        $changed = PartEditor::text(mb_substr($text, 0, $segment['a']).$note->body.mb_substr($text, $segment['b'])) ?? throw new ContractRefused('cannot_apply');
        $version->update(['document' => Document::write($before, $segment['u'], $changed)]);
        self::close($note, 'applied', $by);
        self::anchor($version, $before);
    }

    public static function close(ContractNote $note, string $resolution, User $by): void
    {
        $contract = $note->contract;
        Flow::log($contract, 'note_'.$resolution, $by, ['role' => ContractAccess::role($by, $contract), 'note' => $note->id]);
        $note->update(['resolution' => $resolution, 'resolved_at' => now(), 'resolved_by' => $by->id]);
    }

    /** ينقل ما لم يُعالج إلى نسخة أحدث، ويعيد ربطه بنصها. */
    public static function move(ContractVersion $from, ContractVersion $to): void
    {
        ContractNote::where('contract_version_id', $from->id)->whereNull('resolved_at')->update(['contract_version_id' => $to->id]);
        self::anchor($to, $from->document);
    }

    /**
     * بعد تغير النص تتبع كل ملاحظة نصها. ما حُذف نصه يبقى بلا موضع (a = b = 0) ومعه النص المقتبس.
     *
     * @param  array<string, mixed>  $before
     */
    public static function anchor(ContractVersion $version, array $before): void
    {
        $old = Document::units($before);
        $new = Document::units($version->document);

        foreach (ContractNote::where('contract_version_id', $version->id)->whereNull('resolved_at')->get() as $note) {
            $segments = array_map(
                fn (array $segment): array => self::follow($segment, $old[$segment['u']] ?? '', $new[$segment['u']] ?? ''),
                $note->segments,
            );

            if ($segments !== $note->segments) {
                $note->update(['segments' => $segments]);
            }
        }
    }

    /**
     * @param  array{u: string, a: int, b: int, q: string}  $segment
     * @return array{u: string, a: int, b: int, q: string}
     */
    public static function follow(array $segment, string $old, string $new): array
    {
        if ($old === $new && $segment['b'] > 0) {
            return $segment;
        }

        $length = mb_strlen($segment['q']);
        // ما قبل التغيير يبقى مكانه، وما بعده ينزاح بمقدار الفرق.
        $near = $segment['b'] <= self::common($old, $new) ? $segment['a'] : $segment['a'] + mb_strlen($new) - mb_strlen($old);
        $best = null;

        for ($at = mb_strpos($new, $segment['q']); $at !== false; $at = mb_strpos($new, $segment['q'], $at + 1)) {
            $best = $best === null || abs($at - $near) < abs($best - $near) ? $at : $best;
        }

        return array_replace($segment, ['a' => $best ?? 0, 'b' => $best === null ? 0 : $best + $length]);
    }

    /** عدد الأحرف المتطابقة من أول النصين. */
    private static function common(string $old, string $new): int
    {
        $bytes = strspn($old ^ $new, "\0");

        return mb_strlen(mb_strcut($old, 0, $bytes));
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private static function isLocked(array $document, string $unit): bool
    {
        [$part, $block] = array_pad(explode('.', $unit), 2, null);
        $found = collect(Document::part($document, $part)['blocks'] ?? [])->firstWhere('key', $block);

        return ($found['type'] ?? null) === 'table' && $found['locked'];
    }
}
