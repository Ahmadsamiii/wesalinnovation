<?php

namespace App\Console\Commands;

use App\Enums\PortalSystem;
use App\Models\User;
use App\Support\Roles\RoleChanges;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('portal:role {email : بريد الشركة} {system} {role} {--revoke : يسحب الدور بدل منحه}')]
#[Description('يمنح دورًا في نظام أو يسحبه')]
class ChangeRole extends Command
{
    private const REFUSED = [
        'stale' => 'The roles changed meanwhile. Run the command again.',
        'client' => 'This is an outside account. Outside accounts have no staff roles.',
        'last' => 'This is the only active holder of this role. Grant it to someone else first.',
        'projects' => 'This person has open projects and nobody can receive them. Grant project_manager to someone else first.',
    ];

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

        $result = RoleChanges::change($user, $system, $role, null, (bool) $this->option('revoke'));

        if ($result->refused()) {
            $this->error(self::REFUSED[$result->reason]);

            return self::FAILURE;
        }

        $this->info($result->changed() ? 'Done.' : 'Nothing to change.');

        if ($result->projectsTo !== null) {
            $this->info('Open projects moved to '.$result->projectsTo->email);
        }

        return self::SUCCESS;
    }

    private function listRoles(): void
    {
        $this->error('Unknown system or role. Available:');

        foreach (PortalSystem::cases() as $system) {
            $this->line($system->value.': '.implode(', ', $system->assignableRoles()));
        }
    }
}
