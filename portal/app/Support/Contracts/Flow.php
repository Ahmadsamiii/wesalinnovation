<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\ContractVersion;
use App\Models\User;
use App\Support\Projects\Members;
use App\Support\Roles\RoleTitles;
use Closure;
use Illuminate\Support\Facades\DB;

/** ينقل العقد بين خطواته: من يملك الخطوة، وأين تصل المسودة بعده، وما يُسجَّل. */
class Flow
{
    public const STEPS = ['details', 'request', 'drafting', 'pm_review', 'ceo_approval', 'client_review', 'client_sign', 'ceo_sign', 'done'];

    private const REVIEWS = ['pm_review' => 'pm', 'ceo_approval' => 'ceo', 'client_review' => 'client'];

    /**
     * ينفّذ الفعل والعقد مقفل، بعد التحقق من الخطوة ومن صاحبها. توقيعان في اللحظة نفسها
     * يتنافسان على رقم العقد، فيُعاد التوقيع أكثر من غيره.
     *
     * @param  list<string>  $steps  الخطوات التي يصح فيها الفعل
     * @param  string|null  $seen  الخطوة التي رآها المستخدم، فلا تُنفَّذ ضغطة ثانية ولا صفحة قديمة
     * @param  Closure(Contract): void  $do
     */
    public static function run(Contract $contract, array $steps, ?string $seen, Closure $do): Contract
    {
        return DB::transaction(function () use ($contract, $steps, $seen, $do): Contract {
            $locked = Contract::whereKey($contract->id)->lockForUpdate()->sole();

            if (! in_array($locked->step, $steps, true) || ($seen !== null && $seen !== $locked->step)) {
                throw new StepMoved;
            }

            $do($locked);

            return $locked;
        }, in_array('client_sign', $steps, true) ? 5 : 3);
    }

    public static function mustAct(User $by, Contract $contract): void
    {
        abort_unless(ContractAccess::canAct($by, $contract), 403);
    }

    /** يدخل الخطوة ويبدأ عدّ التذكير من جديد. */
    public static function enter(Contract $contract, string $step): void
    {
        $contract->update([
            'step' => $step, 'step_since' => now(), 'reminders_sent' => 0, 'reminded_on' => null, 'late_notified_at' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function log(Contract $contract, string $type, ?User $by, array $meta = []): void
    {
        $contract->project->events()->create([
            'user_id' => $by?->id, 'type' => 'contract_'.$type, 'meta' => array_filter($meta, fn (mixed $value): bool => $value !== null && $value !== false),
        ]);
    }

    /** الخطوة التي يصل إليها العقد بعد ما ينجزه هذا المستخدم الآن. */
    public static function landing(Contract $contract, User $by): string
    {
        return self::path($contract, $by)[1];
    }

    /** دور المدير التنفيذي شاغر في طريق المسودة، فيلزم من يرسلها سبب مكتوب. */
    public static function needsReason(Contract $contract, User $by): bool
    {
        return in_array('vacant', self::path($contract, $by)[0], true);
    }

    /** @return string نص الزر: «اعتماد وإرسال إلى العميل» مثلًا */
    public static function label(Contract $contract, User $by): string
    {
        $verb = $contract->step === 'drafting' ? 'send' : 'approve';

        if ($contract->step === 'client_review') {
            return __('contracts.server.approve.'.(self::signsNext($contract, $by) ? 'and_sign' : 'client'));
        }

        return RoleTitles::fit(__('contracts.server.'.$verb.'.'.self::landing($contract, $by)), $contract->project->manager);
    }

    /** مالك المشروع هو المفوّض بالتوقيع، فينتقل بعد الموافقة إلى صفحة التوقيع. */
    public static function signsNext(Contract $contract, User $by): bool
    {
        return mb_strtolower((string) $contract->details?->signatory_email) === mb_strtolower($by->email);
    }

    /** طلب العقد: يصل إلى الشؤون القانونية، أو يصوغه مدير المشروع بنفسه إن كان دورها شاغرًا. */
    public static function request(Contract $contract, User $by, ?string $seen, array $data): Contract
    {
        $moved = self::run($contract, ['request'], $seen, function (Contract $locked) use ($by, $data): void {
            self::mustAct($by, $locked);
            $vacant = ContractAccess::legalVacant();

            if ($vacant && blank($data['reason'] ?? null)) {
                throw new ContractRefused('reason');
            }

            $role = ContractAccess::role($by, $locked);
            $locked->update(['requested_by' => $by->id, 'request_note' => $data['note'] ?? null]);
            self::enter($locked, 'drafting');
            Drafts::begin($locked, $by);
            self::log($locked, 'requested', $by, ['role' => $role, 'reason' => $vacant ? $data['reason'] : null]);
        });
        ContractMails::entered($moved, $by);

        return $moved;
    }

    /** إرسال المسودة بعد اكتمالها ومعالجة كل ملاحظة عليها. */
    public static function sendDraft(Contract $contract, User $by, ?string $seen, ?string $reason): Contract
    {
        $moved = self::run($contract, ['drafting'], $seen, function (Contract $locked) use ($by, $reason): void {
            self::mustAct($by, $locked);
            $version = Drafts::working($locked);
            Readiness::check($locked, $version);
            $role = ContractAccess::role($by, $locked);
            $version->update(['sent_at' => now()]);
            $locked->update(['drafter_id' => $by->id]);
            self::log($locked, 'draft_sent', $by, ['role' => $role, 'version' => $version->number, 'self' => $locked->requested_by === $by->id]);
            self::advance($locked, $by, $version, $reason);
        });
        ContractMails::entered($moved, $by);

        return $moved;
    }

    /**
     * اعتماد المسودة من مدير المشروع أو المدير التنفيذي، أو موافقة العميل عليها.
     *
     * @param  array{version: int|string, reason?: ?string}  $data
     */
    public static function approve(Contract $contract, User $by, ?string $seen, array $data): Contract
    {
        $moved = self::run($contract, array_keys(self::REVIEWS), $seen, function (Contract $locked) use ($by, $data): void {
            self::mustAct($by, $locked);
            $version = self::reviewed($locked, (int) $data['version']);

            if (Notes::unsent($locked, $by)->exists()) {
                throw new ContractRefused('notes_unsent');
            }

            $meta = ['role' => ContractAccess::role($by, $locked), 'version' => $version->number];

            if ($locked->step === 'client_review') {
                self::toSignatory($locked, $by, ['version' => $version->sharedNumber()] + $meta);

                return;
            }

            self::log($locked, self::REVIEWS[$locked->step].'_approved', $by, $meta);
            self::advance($locked, $by, $version, $data['reason'] ?? null);
        });
        ContractMails::entered($moved, $by);

        return $moved;
    }

    /** إرسال الملاحظات يعيد العقد إلى الصياغة بنسخة عمل جديدة، ثم يمر بالاعتمادات مرة أخرى. */
    public static function sendNotes(Contract $contract, User $by, ?string $seen, int $versionId): Contract
    {
        $moved = self::run($contract, array_keys(self::REVIEWS), $seen, function (Contract $locked) use ($by, $versionId): void {
            self::mustAct($by, $locked);
            $version = self::reviewed($locked, $versionId);
            $count = Notes::unsent($locked, $by)->update(['sent_at' => now()]);

            if ($count === 0) {
                throw new ContractRefused('no_notes');
            }

            $role = self::REVIEWS[$locked->step];
            $meta = ['role' => ContractAccess::role($by, $locked), 'count' => $count,
                'version' => $role === 'client' ? $version->sharedNumber() : $version->number];
            self::log($locked, $role.'_notes', $by, $meta);
            Drafts::next($locked, $version, $by);
            self::enter($locked, 'drafting');
        });
        ContractMails::notes($moved, $by);

        return $moved;
    }

    /** تسجيل عقد وُقّع خارج البوابة. لمدير النظام وحده. */
    public static function manual(Contract $contract, User $by): void
    {
        $contract = Contract::whereKey($contract->id)->lockForUpdate()->sole();

        if (! $contract->isDone()) {
            $from = $contract->step;
            $contract->update(['effective_at' => now()]);
            self::enter($contract, 'done');
            self::log($contract, 'manual', $by, ['role' => 'admin', 'from' => $from]);
        }
    }

    /** الخطوة التي سُجّل العقد عندها موقّعًا خارج البوابة. وما لا خطوة محفوظة له لا يُتراجع عنه. */
    public static function before(Contract $contract): ?string
    {
        $record = $contract->isOutside() ? $contract->project->events()->where('type', 'contract_manual')->latest('id')->first() : null;

        return $record?->meta['from'] ?? null;
    }

    /** التراجع عن تسجيل خاطئ: يعود العقد إلى الخطوة التي كان فيها. ما وُقّع في البوابة لا يُتراجع عنه. */
    public static function undoManual(Contract $contract, User $by): bool
    {
        $contract = Contract::whereKey($contract->id)->lockForUpdate()->sole();
        $from = self::before($contract);

        if ($from === null) {
            return false;
        }

        $contract->update(['effective_at' => null]);
        self::enter($contract, $from);
        self::log($contract, 'manual_undone', $by, ['role' => 'admin']);

        return true;
    }

    /**
     * ما يُتجاوز بعد الخطوة القائمة، ثم الخطوة التي تتوقف عندها المسودة. من يملك دورين
     * متتاليين يعتمد مرة واحدة، والدور الشاغر يُتجاوز بسبب مكتوب. التوقيع لا يُتجاوز أبدًا.
     *
     * @return array{array<string, 'self'|'vacant'>, string}
     */
    private static function path(Contract $contract, User $by): array
    {
        $passed = [];
        $index = array_search($contract->step, self::STEPS, true) + 1;

        while (($how = self::passes($contract, $by, self::STEPS[$index] ?? 'done')) !== null) {
            $passed[self::STEPS[$index]] = $how;
            $index++;
        }

        return [$passed, self::STEPS[$index] ?? 'done'];
    }

    /** @return 'self'|'vacant'|null */
    private static function passes(Contract $contract, User $by, string $step): ?string
    {
        return match (true) {
            // البديل يعتمد عمن ينوب عنه، فيُجمع اعتماده أيضًا. التوقيع خارج هذا المسار كله.
            $step === 'pm_review' && ContractAccess::manager($contract)?->id === $by->id => 'self',
            $step === 'ceo_approval' && ContractAccess::ceo()->contains('id', $by->id) => 'self',
            $step === 'ceo_approval' && ContractAccess::ceoVacant() => 'vacant',
            default => null,
        };
    }

    private static function advance(Contract $contract, User $by, ContractVersion $version, ?string $reason): void
    {
        [$passed, $landing] = self::path($contract, $by);

        if (in_array('vacant', $passed, true) && blank($reason)) {
            throw new ContractRefused('reason');
        }

        foreach ($passed as $step => $how) {
            $role = self::REVIEWS[$step];
            self::log($contract, $role.($how === 'self' ? '_approved' : '_skipped'), $by, [
                'role' => $how === 'self' ? $role : ContractAccess::role($by, $contract), 'version' => $version->number,
                'self' => $how === 'self', 'reason' => $how === 'vacant' ? $reason : null,
            ]);
        }

        if ($landing === 'client_review') {
            $version->update(['shared_at' => now()]);
            $contract->update(['shared_version_id' => $version->id]);
            self::log($contract, 'shared', null, ['version' => $version->sharedNumber()]);
        }

        self::enter($contract, $landing);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private static function toSignatory(Contract $contract, User $by, array $meta): void
    {
        $details = $contract->details;
        $member = $contract->project->members()->whereNull('stopped_at')
            ->whereHas('user', fn ($user) => $user->where('email', mb_strtolower((string) $details->signatory_email)))->exists();
        $signatory = Members::signatory($contract->project, (string) $details->signatory_email, [
            'name' => (string) $details->signatory_name, 'phone' => $details->signatory_phone,
        ], $by) ?? throw new ContractRefused('signatory');
        $contract->update(['signatory_id' => $signatory->id, 'signatory_added' => ! $member]);
        self::log($contract, 'client_approved', $by, $meta);
        self::enter($contract, 'client_sign');
    }

    private static function reviewed(Contract $contract, int $versionId): ContractVersion
    {
        $version = $contract->current();

        return $version?->id === $versionId ? $version : throw new StepMoved;
    }
}
