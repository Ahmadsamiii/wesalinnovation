<?php

namespace App\Support\Contracts;

use App\Enums\AuditAction;
use App\Enums\LinkPurpose;
use App\Enums\UserStatus;
use App\Mail\ContractMail;
use App\Models\Contract;
use App\Models\Project;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\Audit;
use App\Support\Meetings\MeetingOffer;
use App\Support\Projects\Notify;
use App\Support\Staff\InviteRenewal;
use Illuminate\Support\Collection;

/** رسائل خطوات العقد: واحدة لكل شخص، ولا رسالة لمن نفّذ الخطوة إلا تأكيدًا. */
class ContractMails
{
    private const KEYS = [
        'request' => 'request', 'drafting' => 'drafting', 'pm_review' => 'pm_review', 'ceo_approval' => 'ceo_approval',
        'client_review' => 'draft', 'client_sign' => 'sign', 'ceo_sign' => 'ceo_sign',
    ];

    /** وصل العقد إلى خطوة جديدة: يُبلَّغ من تنتظره. */
    public static function entered(Contract $contract, User $by): void
    {
        if ($contract->isDone()) {
            self::toAll($contract, 'signed', self::parties($contract)->reject(fn (User $user): bool => $user->id === $by->id));
            self::kickoff($contract);

            return;
        }

        $people = ContractAccess::waiting($contract);

        if ($people->isEmpty()) {
            self::toAll($contract, 'nobody', ContractAccess::rescuers($contract));
        }

        $waiting = $people->reject(fn (User $user): bool => $user->id === $by->id);
        self::toAll($contract, self::stopped($contract) ?? self::KEYS[$contract->step], $waiting);

        // من وافق على المسودة يصله تأكيد بما وافق عليه، ومعه بقية المالكين.
        if ($contract->step === 'client_sign') {
            self::toAll($contract, 'approved', ContractAccess::owners($contract)->reject(fn (User $user): bool => $waiting->contains('id', $user->id)));
        }
    }

    /** بعد التوقيع: المفوّض بالتوقيع يختار موعد اجتماع الانطلاق، ما لم يُحدَّد موعده. */
    private static function kickoff(Contract $contract): void
    {
        if ($contract->project->kickoff_date === null && MeetingOffer::kickoff($contract->project->offer_code) !== null) {
            $signatory = ContractAccess::members($contract)->where('id', $contract->signatory_id);
            self::toAll($contract, 'kickoff', $signatory->isNotEmpty() ? $signatory : ContractAccess::owners($contract));
            // مدير المشروع والمدير التنفيذي يعلمان بأن الدعوة أُرسلت.
            $manager = ContractAccess::manager($contract);
            self::toAll($contract, 'kickoff_sent_pm', collect([$manager])->filter());
            self::toAll($contract, 'kickoff_sent_ceo', ContractAccess::ceo()->reject(fn (User $ceo): bool => $ceo->id === $manager?->id));
        }
    }

    /** رسالة خطوة لا يستطيع أحد تنفيذها الآن، أو لا شيء. */
    public static function stopped(Contract $contract): ?string
    {
        return match (true) {
            Signing::blocked($contract) => 'vacant',
            ContractAccess::waiting($contract)->isEmpty() => 'nobody',
            default => null,
        };
    }

    public static function notes(Contract $contract, User $by): void
    {
        self::toAll($contract, 'notes', ContractAccess::waiting($contract)->reject(fn (User $user): bool => $user->id === $by->id));
    }

    public static function returned(Contract $contract, User $by): void
    {
        $owners = ContractAccess::owners($contract);
        self::toAll($contract, $owners->isEmpty() ? 'nobody' : 'returned', $owners->isEmpty() ? ContractAccess::rescuers($contract)
            : $owners->reject(fn (User $user): bool => $user->id === $by->id));
    }

    public static function changeRequested(Contract $contract, User $by): void
    {
        self::toAll($contract, 'change_requested', ContractAccess::rescuers($contract));
    }

    /** بعد أن يفعّل المالك حسابه، أو فور الاعتماد إن كان مفعّلًا: طلب بيانات الجهة. */
    public static function details(User $owner, ?Project $project = null): void
    {
        foreach (self::awaitingDetails($owner, $project) as $contract) {
            self::toAll($contract, 'data', collect([$owner]));
        }
    }

    /** يعدّ التأخر من جديد لمالك انضم أو فعّل حسابه الآن، ما لم يكن معه مالك آخر مفعّل يُذكَّر قبله. */
    public static function restart(User $owner, ?Project $project = null): void
    {
        foreach (self::awaitingDetails($owner, $project) as $contract) {
            if (! ContractAccess::owners($contract)->contains(fn (User $user): bool => $user->id !== $owner->id && $user->isActive())) {
                Flow::enter($contract, 'details');
            }
        }
    }

    /**
     * @return Collection<int, Contract>
     */
    private static function awaitingDetails(User $owner, ?Project $project): Collection
    {
        return Contract::where('step', 'details')->with('project')
            ->when($project !== null, fn ($query) => $query->where('project_id', $project->id))
            ->whereHas('project.members', fn ($members) => $members->where('user_id', $owner->id)->where('role', 'owner')->whereNull('stopped_at'))
            ->get()->toBase();
    }

    public static function mail(Contract $contract, string $key, User $user): ContractMail
    {
        return (new ContractMail($contract, $key, ContractMail::page($contract, $key), self::activation($user)))->greet($user);
    }

    /**
     * رابط تفعيل لمن لم يفعّل حسابه، عميلًا أو مديرًا تنفيذيًا، فلا تصله رسالة لا يستطيع فتح ما فيها.
     * ولا يُبطل روابط الرسائل السابقة، ومنها دعوته. كلها تبطل حين يفعّل حسابه.
     * ومن مضى على دعوته أسبوع بعد انتهائها، ومدير النظام، يصلهما الإشعار بلا رابط تفعيل.
     */
    public static function activation(User $user): ?string
    {
        if (! InviteRenewal::allows($user)) {
            return null;
        }

        $token = AccountLinks::add($user, LinkPurpose::Invite, now()->addHours(config('portal.invite_hours')));
        Audit::record(AuditAction::Invited, $user, meta: ['with' => 'contract_mail']);

        return route('activate', $token);
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private static function toAll(Contract $contract, string $key, Collection $users): void
    {
        foreach ($users->unique('id') as $user) {
            if ($user->status !== UserStatus::Suspended) {
                Notify::send($user, self::mail($contract, $key, $user));
            }
        }
    }

    /**
     * كل من له نسخة من العقد الموقّع.
     *
     * @return Collection<int, User>
     */
    private static function parties(Contract $contract): Collection
    {
        return ContractAccess::owners($contract)
            ->push($contract->signatory, ContractAccess::manager($contract), User::find($contract->drafter_id))
            ->filter()->unique('id')->values();
    }
}
