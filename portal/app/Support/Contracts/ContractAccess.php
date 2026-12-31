<?php

namespace App\Support\Contracts;

use App\Enums\MemberRole;
use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Models\Contract;
use App\Models\User;
use App\Support\Access;
use App\Support\Roles\RoleHolders;
use Illuminate\Support\Collection;

/** من يفتح العقد، وبأي صفة، ومن ينتظره العقد الآن. */
class ContractAccess
{
    /** الصفة التي تنفّذ كل خطوة. */
    public const ACTORS = [
        'details' => 'client', 'request' => 'pm', 'drafting' => 'legal', 'pm_review' => 'pm', 'ceo_approval' => 'ceo',
        'client_review' => 'client', 'client_sign' => 'signatory', 'ceo_sign' => 'ceo',
    ];

    /** خطوات الشركة التي ينفّذها مدير النظام أيضًا. التوقيع ليس منها. */
    public const INTERNAL = ['request', 'drafting', 'pm_review', 'ceo_approval'];

    /** علاقات تحتاجها waiting، تُحمَّل مرة لقائمة من العقود. */
    public const PEOPLE = ['project.manager', 'project.members.user'];

    /**
     * صفات المستخدم في هذا العقد. فارغة: لا يصل إليه.
     *
     * @return list<'client'|'signatory'|'viewer'|'pm'|'legal'|'ceo'|'admin'>
     */
    public static function capacities(User $user, Contract $contract): array
    {
        $role = $contract->project->members()->ofClient()->where('user_id', $user->id)->whereNull('stopped_at')->first()?->role;
        $signs = $role !== null && $contract->signatory_id === $user->id;
        $held = [
            'client' => $role === MemberRole::Owner,
            'signatory' => $signs,
            'viewer' => $role === MemberRole::Viewer && ! $signs,
        ];

        if ($user->isStaff() && $user->isActive()) {
            $held += [
                'pm' => self::manager($contract)?->id === $user->id,
                'legal' => self::lawyers($contract)->contains('id', $user->id),
                'ceo' => self::ceo()->contains('id', $user->id),
                'admin' => Access::isAdmin($user),
            ];
        }

        return array_keys(array_filter($held));
    }

    /** يستطيع تنفيذ الخطوة القائمة. توقيع الشركة لمن مُنح دور المدير التنفيذي باسمه وحده. */
    public static function canAct(User $user, Contract $contract): bool
    {
        $actor = self::ACTORS[$contract->step] ?? null;

        if ($contract->step === 'ceo_sign') {
            return Access::holds($user, PortalSystem::Management, 'ceo');
        }

        $capacities = self::capacities($user, $contract);

        return in_array($actor, $capacities, true)
            || (in_array($contract->step, self::INTERNAL, true) && in_array('admin', $capacities, true));
    }

    /** يفتح قائمة العقود كلها: الشؤون القانونية والمدير التنفيذي ومدير النظام. */
    public static function staff(User $user): bool
    {
        return $user->isStaff() && $user->isActive() && (Access::isAdmin($user)
            || RoleHolders::acting(PortalSystem::Legal, 'lawyer')->contains('id', $user->id)
            || self::ceo()->contains('id', $user->id));
    }

    /** من يعمل للشركة في هذا العقد، ويرى ما لا يراه العميل. */
    public static function isInternal(array $capacities): bool
    {
        return array_intersect(['pm', 'legal', 'ceo', 'admin'], $capacities) !== [];
    }

    /** الصفة المسجلة لمن نفّذ الخطوة القائمة. */
    public static function role(User $user, Contract $contract): string
    {
        $actor = self::ACTORS[$contract->step];

        // مدير المشروع يصوغ بصفته، لا بصفة الشؤون القانونية التي لا مسؤول لها.
        if ($actor === 'legal' && self::legalVacant() && self::manager($contract)?->id === $user->id) {
            return 'pm';
        }

        return in_array($actor, self::capacities($user, $contract), true) ? $actor : 'admin';
    }

    /** من يطلب العقد هو من يصوغه: هو المحامي نفسه، أو لا مسؤول للشؤون القانونية. */
    public static function draftsOwn(User $user, Contract $contract): bool
    {
        return self::legalVacant() || self::lawyers($contract)->contains('id', $user->id);
    }

    /**
     * من ينتظرهم العقد الآن. خطوة الشركة التي لا صاحب لها تصل إلى مدير النظام.
     *
     * @return Collection<int, User>
     */
    public static function waiting(Contract $contract, Roster $roster = new Roster): Collection
    {
        $people = match ($contract->step) {
            'details', 'client_review' => self::owners($contract),
            'request', 'pm_review' => collect([self::manager($contract, $roster)]),
            'drafting' => self::lawyers($contract, $roster),
            'ceo_approval' => $roster->expected(PortalSystem::Management, 'ceo', 'acting'),
            'client_sign' => self::members($contract)->where('id', $contract->signatory_id),
            'ceo_sign' => $roster->expected(PortalSystem::Management, 'ceo', 'granted'),
            default => collect(),
        };
        $people = $people->filter(fn (?User $user): bool => $user !== null && $user->status !== UserStatus::Suspended)->values()->toBase();
        $internal = [...self::INTERNAL, 'ceo_sign'];

        return $people->isEmpty() && in_array($contract->step, $internal, true) ? self::admins($roster) : $people;
    }

    /**
     * من يحل خطوة لا أحد يستلمها، كمفوّض أُوقف وصوله: مدير المشروع، أو مدير النظام.
     *
     * @return Collection<int, User>
     */
    public static function rescuers(Contract $contract, Roster $roster = new Roster): Collection
    {
        $manager = self::manager($contract, $roster);

        return $manager === null ? self::admins($roster) : collect([$manager]);
    }

    /** مدير المشروع إن كان حسابه مفعّلًا، وإلا بديل الدور. */
    public static function manager(Contract $contract, Roster $roster = new Roster): ?User
    {
        $project = $contract->project;
        // المشروع قد ينتقل إلى مدير آخر بعد تحميل العلاقة.
        $loaded = $project->relationLoaded('manager') && $project->manager?->id === $project->manager_id;
        $manager = $loaded ? $project->manager : User::find($project->manager_id);

        return $manager !== null && $manager->isStaff() && $manager->isActive()
            ? $manager : $roster->backup(PortalSystem::Projects, 'project_manager');
    }

    /**
     * من يصوغ العقد: المحامي أو بديله، فإن كان الدور شاغرًا فمدير المشروع نفسه.
     *
     * @return Collection<int, User>
     */
    public static function lawyers(Contract $contract, Roster $roster = new Roster): Collection
    {
        $acting = $roster->acting(PortalSystem::Legal, 'lawyer');

        return $acting->isNotEmpty() ? $acting : collect(array_filter([self::manager($contract, $roster)]));
    }

    /** لا محامي ولا بديل له. */
    public static function legalVacant(): bool
    {
        return RoleHolders::acting(PortalSystem::Legal, 'lawyer')->isEmpty();
    }

    /** لا مدير تنفيذي ولا بديل له، ولا من دُعي إلى المنصب. المدعو تنتظره المسودة حتى يفعّل حسابه. */
    public static function ceoVacant(): bool
    {
        return (new Roster)->expected(PortalSystem::Management, 'ceo', 'acting')->isEmpty();
    }

    /**
     * @return Collection<int, User>
     */
    public static function ceo(Roster $roster = new Roster): Collection
    {
        return $roster->acting(PortalSystem::Management, 'ceo');
    }

    /**
     * @return Collection<int, User>
     */
    public static function owners(Contract $contract): Collection
    {
        return self::members($contract, MemberRole::Owner);
    }

    /**
     * أعضاء العميل الذين لم يتوقف وصولهم.
     *
     * @return Collection<int, User>
     */
    private static function members(Contract $contract, ?MemberRole $role = null): Collection
    {
        $project = $contract->project;
        $members = $project->relationLoaded('members') ? $project->members : $project->members()->with('user')->get();

        return $members->whereNull('stopped_at')->whereIn('role', $role === null ? MemberRole::client() : [$role])->pluck('user')->toBase();
    }

    /**
     * @return Collection<int, User>
     */
    public static function admins(Roster $roster = new Roster): Collection
    {
        return $roster->granted(PortalSystem::Admin, 'system_admin');
    }
}
