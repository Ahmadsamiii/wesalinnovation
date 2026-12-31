<?php

namespace App\Support\Projects;

use App\Models\Contract;
use App\Models\Project;
use App\Models\User;
use App\Support\Access;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\ContractMails;
use App\Support\Contracts\Tasks;
use App\Support\DayFormat;
use App\Support\Roles\RoleTitles;

/**
 * الخطوة التي يقف عندها المشروع، ومن ينجزها. لكل صفة نصها، فيعرف من يفتح المشروع
 * ما المطلوب منه الآن، أو من ينتظره المشروع.
 *
 * @phpstan-type Step array{mine: bool, title: string, about: string, url: string, action: string}
 */
class NextStep
{
    private const STAGES = ['offer', 'contract', 'kickoff', 'work', 'handover'];

    private const AT = ['awaiting_contract' => 1, 'contract_signed' => 2, 'in_progress' => 3, 'awaiting_approval' => 3, 'delivered' => 4, 'support' => 4, 'closed' => 5];

    /** @return Step|null */
    public static function of(Project $project, User $user, string $role): ?array
    {
        // الخطوات كلها بين الشركة والعميل، ومنها العقد والاعتماد. لا شيء منها عند مقدم الخدمة.
        if ($role === 'team') {
            return null;
        }

        $step = match ($project->status) {
            'awaiting_contract' => self::contract($project, $user, $role),
            'contract_signed' => $role === 'manager'
                ? self::mine('kickoff', '#manage-title')
                : self::wait('kickoff', route('contract.show', $project), $project),
            'in_progress', 'awaiting_approval' => self::work($project, $role),
            'delivered' => $role === 'manager' ? self::mine('support', '#manage-title') : self::wait('delivered', route('projects.deliverables', $project), $project),
            default => null,
        };
        $fit = fn (string $text): string => RoleTitles::fit($text, $project->manager);

        return $step === null ? null : ['title' => $fit($step['title']), 'about' => $fit($step['about'])] + $step;
    }

    /**
     * مراحل المشروع من اعتماد العرض إلى التسليم.
     *
     * @return list<array{label: string, state: 'done'|'now'|'next'}>
     */
    public static function stages(Project $project): array
    {
        $at = self::AT[$project->status] ?? 1;
        // الموعد المحدد لم يحن بعد: المشروع ما زال قبل الانطلاق.
        $at = $at === 3 && self::beforeKickoff($project) ? 2 : $at;

        return array_map(fn (string $stage, int $index): array => [
            'label' => __('guide.stage.'.$stage), 'state' => $index < $at ? 'done' : ($index === $at ? 'now' : 'next'),
        ], self::STAGES, array_keys(self::STAGES));
    }

    /** @return Step */
    private static function contract(Project $project, User $user, string $role): array
    {
        $contract = Contract::of($project);
        $url = route('contract.show', $project);

        // خطوة لا يستطيع أحد تنفيذها الآن: يُعرض ما يحلها، لا اسم من ينتظره العقد.
        if ($role === 'manager' && ($stopped = ContractMails::stopped($contract)) !== null && $contract->step !== 'details') {
            return match (true) {
                $stopped === 'nobody' => self::mine('nobody', $url),
                Access::isAdmin($user) => self::mine('vacant', route('admin.roles')),
                default => self::wait('vacant', $url, $project),
            };
        }

        if (Tasks::awaits($contract, $user)) {
            $self = $contract->step === 'request' && ContractAccess::draftsOwn($user, $contract);

            return self::step(true, 'mine.contract.'.($self ? 'request_self' : $contract->step), $url, __('contracts.server.task_action.'.$contract->step));
        }

        // لا مالك مفعّل يكمل البيانات، فالبداية من حسابات الجهة.
        if ($role === 'manager' && $contract->step === 'details' && Gates::owners($project)->isEmpty()) {
            return self::owner($project);
        }

        $self = $role === 'manager' && $contract->step === 'drafting' && ContractAccess::legalVacant();

        return self::step(false, 'wait.contract.'.($role === 'manager' ? 'staff.' : 'client.').$contract->step.($self ? '_self' : ''), $url, __('guide.wait.contract.action'));
    }

    /** @return Step */
    private static function owner(Project $project): array
    {
        $invited = $project->members()->where('role', 'owner')->whereNull('stopped_at')->exists();
        $url = route('projects.people', $project);

        return $invited ? self::wait('activation', $url, $project) : self::mine('owner', $url);
    }

    /** @return Step */
    private static function work(Project $project, string $role): array
    {
        $gate = $project->gates()->where('status', 'open')->orderBy('working_day')->first();

        if ($gate !== null) {
            $names = ['name' => $gate->text('name')];
            $url = route('projects.approvals', $project);

            return $role === 'owner' ? self::mine('gate', $url, $names) : self::wait('gate', $url, $project, $names);
        }

        if ($role === 'owner' && ($left = $project->needs()->whereNull('done_at')->count()) > 0) {
            return self::mine('needs', route('projects.needs', $project), ['count' => $left]);
        }

        if (self::beforeKickoff($project)) {
            $date = $project->kickoff_date->locale(app()->getLocale())->isoFormat(DayFormat::short());

            return self::wait('before', route('projects.roadmap', $project), $project, ['date' => $date]);
        }

        return $role === 'manager' ? self::managing($project) : self::wait('work', route('projects.roadmap', $project), $project);
    }

    /** ما على مدير المشروع حتى تُفتح نقطة الاعتماد التالية. */
    private static function managing(Project $project): array
    {
        $gate = $project->gates()->where('status', '!=', 'approved')->orderBy('working_day')->first();
        $blocker = $gate === null ? 'none' : Gates::blocker($project, $gate);

        return match ($blocker) {
            null => self::mine('open_gate', route('projects.approvals', $project), ['name' => $gate->text('name')]),
            'no_owner' => self::owner($project),
            'deliverables_missing', 'no_new_version' => self::mine($blocker, route('projects.deliverables', $project), ['name' => $gate->text('name')]),
            default => self::mine('tasks', route('projects.roadmap', $project)),
        };
    }

    private static function beforeKickoff(Project $project): bool
    {
        return $project->kickoff_date !== null && $project->kickoff_date->toDateString() > WorkingDays::today()->toDateString();
    }

    /**
     * @param  array<string, string|int>  $words
     * @return Step
     */
    private static function mine(string $key, string $url, array $words = []): array
    {
        return self::step(true, 'mine.'.$key, $url, __('guide.mine.'.$key.'.action'), $words);
    }

    /**
     * @param  array<string, string|int>  $words
     * @return Step
     */
    private static function wait(string $key, string $url, Project $project, array $words = []): array
    {
        return self::step(false, 'wait.'.$key, $url, __('guide.wait.'.$key.'.action'), $words + ['manager' => $project->text('manager_name')]);
    }

    /**
     * @param  array<string, string|int>  $words
     * @return Step
     */
    private static function step(bool $mine, string $key, string $url, string $action, array $words = []): array
    {
        return [
            'mine' => $mine, 'title' => __('guide.'.$key.'.title', $words), 'about' => __('guide.'.$key.'.about', $words),
            'url' => $url, 'action' => $action,
        ];
    }
}
