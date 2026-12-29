<?php

namespace App\Support\Roles;

use App\Enums\AuditAction;
use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Models\RoleAssignment;
use App\Models\RoleBackup;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/** البديل لكل دور. مدير النظام لا بديل له: صلاحيته لا يحملها غيره. */
class RoleBackups
{
    /**
     * @return array<string, list<array{role: string, holders: list<User>, waiting: list<User>, backup: ?User, takesBackup: bool}>>
     */
    public static function overview(): array
    {
        $granted = RoleAssignment::query()->get()->groupBy(fn (RoleAssignment $row): string => $row->system->value.'.'.$row->role);
        $people = User::whereIn('id', $granted->flatten()->pluck('user_id'))->orderBy('id')->get();
        $backups = RoleBackup::with('user')->get()->keyBy(fn (RoleBackup $row): string => $row->system->value.'.'.$row->role);
        $systems = [];

        foreach (PortalSystem::forAdmin() as $system) {
            foreach ($system->assignableRoles() as $role) {
                $key = $system->value.'.'.$role;
                $holders = $people->whereIn('id', $granted->get($key)?->pluck('user_id') ?? []);
                $systems[$system->value][] = [
                    'role' => $role,
                    'holders' => $holders->filter(fn (User $user): bool => $user->isActive())->values()->all(),
                    'waiting' => $holders->where('status', UserStatus::Invited)->values()->all(),
                    'backup' => $backups->get($key)?->user,
                    'takesBackup' => self::takes($system),
                ];
            }
        }

        return $systems;
    }

    /** البدلاء المحفوظون في سطر واحد، لمقارنة ما رآه المستخدم بما هو محفوظ. */
    public static function fingerprint(): string
    {
        return RoleBackup::query()->get()->map(fn (RoleBackup $row): string => $row->system->value.'.'.$row->role.':'.$row->user_id)
            ->sort()->implode(',');
    }

    /**
     * يحفظ البدلاء كلهم، أو يعيد سبب الرفض ولا يحفظ شيئًا.
     *
     * @param  array<string, array<string, int|string|null>>  $wanted  رقم البديل حسب النظام والدور
     * @param  string  $seen  البدلاء كما كانوا حين فُتحت الصفحة
     * @return 'stale'|'invalid'|null
     */
    public static function save(array $wanted, User $by, string $seen): ?string
    {
        return DB::transaction(function () use ($wanted, $by, $seen): ?string {
            RoleChanges::lock();

            if ($seen !== self::fingerprint()) {
                return 'stale';
            }

            $active = RoleHolders::activeStaff()->pluck('id')->all();
            $current = RoleBackup::query()->lockForUpdate()->get();
            $changes = [];

            foreach (array_filter(PortalSystem::cases(), self::takes(...)) as $system) {
                foreach (array_intersect($system->assignableRoles(), array_keys($wanted[$system->value] ?? [])) as $role) {
                    $before = $current->first(fn (RoleBackup $row): bool => $row->system === $system && $row->role === $role)?->user_id;
                    $after = (int) $wanted[$system->value][$role] ?: null;

                    if ($after === $before) {
                        continue;
                    }

                    if ($after !== null && ! in_array($after, $active, true)) {
                        return 'invalid';
                    }

                    $changes[] = [$system, $role, $before, $after];
                }
            }

            foreach ($changes as $change) {
                self::set($change, $by);
            }

            return null;
        });
    }

    private static function takes(PortalSystem $system): bool
    {
        return $system !== PortalSystem::Admin;
    }

    /**
     * @param  array{0: PortalSystem, 1: string, 2: ?int, 3: ?int}  $change  النظام والدور والبديل قبل وبعد
     */
    private static function set(array $change, User $by): void
    {
        [$system, $role, $before, $after] = $change;
        $key = ['system' => $system, 'role' => $role];

        $after === null
            ? RoleBackup::where($key)->delete()
            : RoleBackup::updateOrCreate($key, ['user_id' => $after]);

        Audit::record(AuditAction::RoleBackupSet, User::find($after ?? $before), meta: [
            'system' => $system->value, 'role' => $role, 'before' => $before, 'after' => $after, 'by' => $by->id,
        ]);
    }
}
