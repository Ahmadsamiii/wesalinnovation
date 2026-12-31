<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Models\Department;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('portal:member {email : بريد الشركة} {code? : رمز القسم} {--none : يخرجه من قسمه}')]
#[Description('ينقل صاحب حساب إلى قسم أو يخرجه منه')]
class MoveMember extends Command
{
    public function handle(): int
    {
        $user = User::where('email', mb_strtolower($this->argument('email')))->first();
        $code = $this->argument('code');
        $department = $code === null ? null : Department::where('code', $code)->first();

        if (! $user?->isStaff() || ($department === null && ! $this->option('none')) || ($code !== null && $this->option('none'))) {
            $this->error('Give an existing staff account and either a department code or --none.');

            return self::FAILURE;
        }

        $before = $user->department_id;

        if ($before === $department?->id) {
            $this->info('Nothing to change.');

            return self::SUCCESS;
        }

        $user->forceFill(['department_id' => $department?->id])->save();
        Audit::record(AuditAction::MemberMoved, $user, meta: [
            'before' => $before, 'after' => $department?->id, 'by' => Audit::operator(),
        ]);
        $this->info('Done.');

        return self::SUCCESS;
    }
}
