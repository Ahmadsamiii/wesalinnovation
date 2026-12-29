<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\PortalSystem;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('portal:role {email : بريد الشركة} {system} {role} {--revoke : يسحب الدور بدل منحه}')]
#[Description('يمنح دورًا في نظام أو يسحبه')]
class ChangeRole extends Command
{
    public function handle(): int
    {
        $user = User::where('email', mb_strtolower($this->argument('email')))->first();
        $system = PortalSystem::tryFrom($this->argument('system'));
        $role = $this->argument('role');

        if ($user === null) {
            $this->error('No account for this email.');

            return self::FAILURE;
        }

        if ($system === null || ! in_array($role, $system->assignableRoles(), true)) {
            $this->listRoles();

            return self::FAILURE;
        }

        $this->apply($user, $system, $role);

        return self::SUCCESS;
    }

    /** يُسجَّل التغيير الفعلي وحده: لا منح لممنوح، ولا سحب لما ليس عنده. */
    private function apply(User $user, PortalSystem $system, string $role): void
    {
        $key = ['user_id' => $user->id, 'system' => $system, 'role' => $role];
        $changed = $this->option('revoke')
            ? RoleAssignment::where($key)->delete() > 0
            : RoleAssignment::firstOrCreate($key)->wasRecentlyCreated;

        if (! $changed) {
            $this->info('Nothing to change.');

            return;
        }

        $action = $this->option('revoke') ? AuditAction::RoleRevoked : AuditAction::RoleGranted;
        Audit::record($action, $user, meta: ['system' => $system->value, 'role' => $role, 'by' => Audit::operator()]);
        $this->info('Done.');
    }

    private function listRoles(): void
    {
        $this->error('Unknown system or role. Available:');

        foreach (PortalSystem::cases() as $system) {
            $this->line($system->value.': '.implode(', ', $system->assignableRoles()));
        }
    }
}
