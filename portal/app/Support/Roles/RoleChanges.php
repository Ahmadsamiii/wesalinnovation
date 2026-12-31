<?php

namespace App\Support\Roles;

use App\Enums\AuditAction;
use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Events\RolesChanged;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Audit;
use App\Support\Notices\Notices;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** الباب الوحيد لمنح الأدوار وسحبها، من الشاشة ومن الطرفية. */
class RoleChanges
{
    private const MANAGER = ['projects', 'project_manager'];

    /** لا يبقى أحدهما بلا صاحب ولو جاء السحب من الطرفية. */
    private const ALWAYS_HELD = [['management', 'ceo'], ['admin', 'system_admin']];

    /**
     * يجعل أدوار الموظف هي المطلوبة وحدها، أو يرفض التغيير كله.
     *
     * @param  array<string, list<string>>  $wanted  الأدوار المطلوبة حسب النظام
     * @param  ?User  $by  صاحب التغيير من الشاشة، أو null من الطرفية
     * @param  ?string  $seen  الأدوار التي رآها قبل الحفظ، فلا تمحو صفحة قديمة ما غيّره سواه
     */
    public static function save(User $target, array $wanted, ?User $by, ?string $seen = null): RoleChangeResult
    {
        if (! $target->isStaff()) {
            return RoleChangeResult::refuse('client');
        }

        return DB::transaction(function () use ($target, $wanted, $by, $seen): RoleChangeResult {
            $all = self::lock();

            if ($seen !== null && $seen !== self::fingerprint($all->where('user_id', $target->id))) {
                return RoleChangeResult::refuse('stale');
            }

            $held = self::known(self::held($target, $all));
            $wanted = self::known($wanted);
            $granted = self::without($wanted, $held);
            $revoked = self::without($held, $wanted);

            return self::refusal($target, $revoked, $all, $by) ?? self::apply($target, $granted, $revoked, $by);
        });
    }

    /** يمنح دورًا واحدًا أو يسحبه، وتبقى بقية الأدوار كما هي. */
    public static function change(User $target, PortalSystem $system, string $role, ?User $by, bool $revoke = false): RoleChangeResult
    {
        return DB::transaction(function () use ($target, $system, $role, $by, $revoke): RoleChangeResult {
            $wanted = self::held($target, self::lock());
            $others = array_values(array_diff($wanted[$system->value] ?? [], [$role]));
            $wanted[$system->value] = $revoke ? $others : [...$others, $role];

            return self::save($target, $wanted, $by);
        });
    }

    /** هل يبقى الدور بلا صاحب مفعّل إن سُحب منه؟ من لم يفعّل حسابه بعد ليس صاحبًا للدور. */
    public static function isLast(User $target, PortalSystem $system, string $role): bool
    {
        return $target->status !== UserStatus::Invited
            && RoleAssignment::where(['user_id' => $target->id, 'system' => $system, 'role' => $role])->exists()
            && RoleHolders::granted($system, $role)->except($target->id)->isEmpty();
    }

    /**
     * أدوار الموظف في سطر واحد بترتيب ثابت، لمقارنة ما رآه المستخدم بما هو محفوظ.
     *
     * @param  Collection<int, RoleAssignment>  $rows
     */
    public static function fingerprint(Collection $rows): string
    {
        return $rows->map(fn (RoleAssignment $row): string => $row->system->value.'.'.$row->role)->sort()->implode(',');
    }

    /**
     * يقفل المنح كلها، فلا يسحب اثنان آخر صاحبين لدور في لحظة واحدة.
     *
     * @return Collection<int, RoleAssignment>
     */
    public static function lock(): Collection
    {
        return RoleAssignment::query()->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * @param  Collection<int, RoleAssignment>  $all
     * @return array<string, list<string>>
     */
    private static function held(User $target, Collection $all): array
    {
        $held = [];

        foreach ($all->where('user_id', $target->id) as $row) {
            $held[$row->system->value][] = $row->role;
        }

        return $held;
    }

    /**
     * أزواج بترتيب الأنظمة. ما ليس دورًا معروفًا في نظامه لا يُؤخذ.
     *
     * @param  array<string, list<string>>  $roles
     * @return list<array{0: string, 1: string}>
     */
    private static function known(array $roles): array
    {
        $pairs = [];

        foreach (PortalSystem::cases() as $system) {
            foreach (array_intersect($system->assignableRoles(), $roles[$system->value] ?? []) as $role) {
                $pairs[] = [$system->value, $role];
            }
        }

        return $pairs;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     * @param  list<array{0: string, 1: string}>  $excluded
     * @return list<array{0: string, 1: string}>
     */
    private static function without(array $pairs, array $excluded): array
    {
        return array_values(array_filter($pairs, fn (array $pair): bool => ! in_array($pair, $excluded, true)));
    }

    /**
     * @param  list<array{0: string, 1: string}>  $revoked
     * @param  Collection<int, RoleAssignment>  $all
     */
    private static function refusal(User $target, array $revoked, Collection $all, ?User $by): ?RoleChangeResult
    {
        $active = RoleHolders::activeStaff()->whereIn('id', $all->pluck('user_id')->unique())->lockForUpdate()->pluck('id');

        foreach ($revoked as $pair) {
            $holders = $all->filter(fn (RoleAssignment $row): bool => $row->system->value === $pair[0]
                && $row->role === $pair[1] && $active->contains($row->user_id))->pluck('user_id');
            $last = $target->status !== UserStatus::Invited && $holders->reject($target->id)->isEmpty();

            if ($last && ($by !== null || in_array($pair, self::ALWAYS_HELD, true))) {
                return RoleChangeResult::refuse('last', $pair);
            }
        }

        $orphans = in_array(self::MANAGER, $revoked, true) && ProjectHandover::receiver($target) === null
            && ProjectHandover::open($target)->exists();

        return $orphans ? RoleChangeResult::refuse('projects', self::MANAGER) : null;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $granted
     * @param  list<array{0: string, 1: string}>  $revoked
     */
    private static function apply(User $target, array $granted, array $revoked, ?User $by): RoleChangeResult
    {
        $projectsTo = null;

        foreach ($granted as [$system, $role]) {
            RoleAssignment::create(['user_id' => $target->id, 'system' => $system, 'role' => $role]);
            self::log(AuditAction::RoleGranted, $target, [$system, $role], $by);
        }

        if (in_array(self::MANAGER, $revoked, true) && ($to = ProjectHandover::receiver($target)) !== null) {
            $projectsTo = ProjectHandover::move($target, $to, $by) > 0 ? $to : null;
        }

        foreach ($revoked as $pair) {
            RoleAssignment::where(['user_id' => $target->id, 'system' => $pair[0], 'role' => $pair[1]])->delete();
            self::log(AuditAction::RoleRevoked, $target, $pair, $by, $pair === self::MANAGER ? $projectsTo : null);
        }

        if ($revoked !== []) {
            Notices::trim($target);
        }

        if ($granted !== [] || $revoked !== []) {
            RolesChanged::dispatch($target, $granted, $revoked);
        }

        return new RoleChangeResult($granted, $revoked, $projectsTo);
    }

    /**
     * @param  array{0: string, 1: string}  $pair
     */
    private static function log(AuditAction $action, User $target, array $pair, ?User $by, ?User $projectsTo = null): void
    {
        Audit::record($action, $target, meta: [
            'system' => $pair[0], 'role' => $pair[1], 'by' => $by?->id ?? Audit::operator(),
        ] + ($projectsTo === null ? [] : ['projects_to' => $projectsTo->id]));
    }
}
