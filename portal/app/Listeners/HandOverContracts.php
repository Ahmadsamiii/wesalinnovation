<?php

namespace App\Listeners;

use App\Enums\PortalSystem;
use App\Events\RolesChanged;
use App\Mail\ReminderMail;
use App\Models\Contract;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\ContractMails;
use App\Support\Contracts\Roster;
use App\Support\Projects\Notify;
use App\Support\Roles\RoleHolders;

/** من انتقل إليه دور له خطوات عقود مفتوحة يصله خبرها في رسالة واحدة. */
class HandOverContracts
{
    private const STEPS = [
        'legal.lawyer' => ['drafting'], 'management.ceo' => ['ceo_approval', 'ceo_sign'], 'projects.project_manager' => ['request', 'pm_review'],
    ];

    /** الدور حُفظ قبل هذا، فلا يُلغيه تعذّر رسالة. */
    public function handle(RolesChanged $event): void
    {
        rescue(fn () => $this->notify($event));
    }

    private function notify(RolesChanged $event): void
    {
        foreach ($event->granted as $pair) {
            $this->tell($event->user, self::STEPS[implode('.', $pair)] ?? []);
        }

        foreach ($event->revoked as [$system, $role]) {
            $this->replace($system, $role);
        }
    }

    /** بعد سحب الدور: البديل حين يشغر، ومدير المشروع الجديد لما انتقل إليه من مشاريع. */
    private function replace(string $system, string $role): void
    {
        $steps = self::STEPS[$system.'.'.$role] ?? [];
        $case = PortalSystem::from($system);

        if ($system === 'projects') {
            $moved = Contract::whereIn('step', $steps)->whereHas('project.events', fn ($events) => $events
                ->where('type', 'manager_changed')->where('created_at', '>=', now()->subMinute()))->with('project')->get();
            $moved->map(fn (Contract $contract): ?User => ContractAccess::manager($contract))->filter()->unique('id')
                ->each(fn (User $user) => $this->tell($user, $steps));

            return;
        }

        if (RoleHolders::isVacant($case, $role) && ($backup = RoleHolders::backup($case, $role)) !== null) {
            $this->tell($backup, $steps);
        }
    }

    /**
     * @param  list<string>  $steps
     */
    private function tell(User $user, array $steps): void
    {
        $roster = new Roster;
        $contracts = Contract::whereIn('step', $steps)->with(ContractAccess::PEOPLE)->get()
            ->filter(fn (Contract $contract): bool => ContractAccess::waiting($contract, $roster)->contains('id', $user->id));

        if ($contracts->isNotEmpty()) {
            Notify::send($user, new ReminderMail($contracts->values(), 'assigned', ContractMails::activation($user)));
        }
    }
}
