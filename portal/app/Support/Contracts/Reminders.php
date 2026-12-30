<?php

namespace App\Support\Contracts;

use App\Enums\UserStatus;
use App\Mail\PortalMail;
use App\Mail\ReminderMail;
use App\Models\Contract;
use App\Models\User;
use App\Support\Projects\WorkingDays;
use App\Support\SafeMail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * تذكير يومي بالعقود المتوقفة. لكل شخص رسالة واحدة تجمع ما ينتظره وما تأخر عند غيره.
 * يُعد الموعد نفسه لا وصول الرسالة، فيصل خبر التأخر إلى المدير ولو تعذّر البريد.
 */
class Reminders
{
    private const CLIENT_STEPS = ['details', 'client_review', 'client_sign'];

    private Roster $roster;

    /** @var array<int, array{user: User, due: list<Contract>, late: list<Contract>}> */
    private array $people = [];

    private function __construct()
    {
        $this->roster = new Roster;
    }

    public static function run(): void
    {
        $today = WorkingDays::today();

        // لا رسائل في الإجازات.
        if (WorkingDays::count($today, $today) > 0) {
            (new self)->remind($today);
            ActivationReminders::run($today);
        }
    }

    private function remind(CarbonImmutable $today): void
    {
        $due = Contract::where('step', '!=', 'done')->with(['details', ...ContractAccess::PEOPLE])->get()
            ->filter(fn (Contract $contract): bool => $this->isDue($contract, $today));

        foreach ($due as $contract) {
            $this->collect($contract);
        }

        foreach ($this->people as ['user' => $user, 'due' => $waiting, 'late' => $late]) {
            if (self::deliver($user, self::mail($user, collect($waiting), collect($late)))) {
                self::mark($late, fn (): array => ['late_notified_at' => now()]);
            }
        }

        self::mark($due->all(), fn (Contract $contract): array => [
            'reminders_sent' => $contract->reminders_sent + 1, 'reminded_on' => $today->toDateString(),
        ]);
    }

    /** مضى على الخطوة أو على آخر تذكير ما يكفي من أيام العمل. ما لا ينتظره أحد يُذكَّر به المدير يوميًا. */
    private function isDue(Contract $contract, CarbonImmutable $today): bool
    {
        $last = $contract->reminded_on?->toDateString() ?? ($contract->step_since ?? $contract->created_at)->copy()->timezone('Asia/Riyadh')->toDateString();
        $client = in_array($contract->step, self::CLIENT_STEPS, true) && ContractAccess::waiting($contract, $this->roster)->isNotEmpty();
        $every = config($client ? 'contracts.client_reminder_days' : 'contracts.staff_reminder_days');

        return WorkingDays::count(CarbonImmutable::parse($last)->addDay(), $today) >= $every;
    }

    /** يوزّع العقد على من ينتظرهم، وإن تأخر فعلى من يُبلَّغ بتأخره. */
    private function collect(Contract $contract): void
    {
        $holders = ContractAccess::waiting($contract, $this->roster);
        $holders = $holders->isEmpty() ? ContractAccess::rescuers($contract, $this->roster) : $holders;

        // من لم يفعّل حسابه لا يستطيع كتابة البيانات، وله تذكير بالتفعيل.
        $able = $contract->step === 'details' ? $holders->reject(ActivationReminders::awaits(...)) : $holders;

        foreach ($able as $user) {
            $this->add($user, 'due', $contract);
        }

        if ($contract->reminders_sent >= config('contracts.late_after') && $contract->late_notified_at === null) {
            foreach ($this->told($contract, $holders) as $user) {
                $this->add($user, 'late', $contract);
            }
        }
    }

    /**
     * من يُبلَّغ بالتأخر: مدير المشروع، ثم المدير التنفيذي، ثم مدير النظام. ولا يُبلَّغ أحد بتأخر نفسه.
     *
     * @param  Collection<int, User>  $holders
     * @return Collection<int, User>
     */
    private function told(Contract $contract, Collection $holders): Collection
    {
        $managers = collect(array_filter([ContractAccess::manager($contract, $this->roster)]));

        foreach ([$managers, ContractAccess::ceo($this->roster), ContractAccess::admins($this->roster)] as $people) {
            $others = $people->reject(fn (User $user): bool => $holders->contains('id', $user->id));

            if ($others->isNotEmpty()) {
                return $others;
            }
        }

        return collect();
    }

    /** @param  'due'|'late'  $list */
    private function add(User $user, string $list, Contract $contract): void
    {
        $this->people[$user->id] ??= ['user' => $user, 'due' => [], 'late' => []];
        $this->people[$user->id][$list][] = $contract;
    }

    /**
     * @param  Collection<int, Contract>  $due
     * @param  Collection<int, Contract>  $late
     */
    private static function mail(User $user, Collection $due, Collection $late): PortalMail
    {
        if ($due->count() + $late->count() > 1) {
            $key = $late->isEmpty() ? 'many' : ($due->isEmpty() ? 'late' : 'mixed');

            return (new ReminderMail($due, $key, ContractMails::activation($user), $late))->greet($user);
        }

        $contract = $due->first() ?? $late->first();

        return ContractMails::mail($contract, $due->isEmpty() ? 'late' : ContractMails::stopped($contract) ?? 'r_'.$contract->step, $user);
    }

    /**
     * يُكتب على الخطوة التي قُرئت وحدها، فلا يُعد التذكير على خطوة انتقل إليها العقد الآن.
     *
     * @param  array<int, Contract>  $contracts
     * @param  callable(Contract): array<string, mixed>  $changes
     */
    private static function mark(array $contracts, callable $changes): void
    {
        foreach ($contracts as $contract) {
            Contract::whereKey($contract->id)->where('step', $contract->step)->update($changes($contract));
        }
    }

    private static function deliver(User $user, PortalMail $mail): bool
    {
        return $user->status !== UserStatus::Suspended
            && SafeMail::send($user->inbox(), $mail, $user->locale ?: 'ar', $user->id);
    }
}
