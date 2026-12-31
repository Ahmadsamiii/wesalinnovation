<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Staff\Suspension;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('portal:suspend {email : بريد الدخول} {--restore : إعادة الحساب الموقوف}')]
#[Description('يوقف حسابًا فلا يدخل ولا تصله رسائل، أو يعيده')]
class SuspendUser extends Command
{
    public function handle(): int
    {
        $user = User::where('email', Str::lower((string) $this->argument('email')))->first();

        if ($user === null) {
            return $this->refuse('No account with this email.');
        }

        // المالك يوقَف ويعاد من شاشة أشخاص المشروع، فلا يتعارض أمران على حساب واحد.
        if ($user->isClient()) {
            return $this->refuse('This is a client account. Stop it from the project people screen.');
        }

        if ($user->isProvider()) {
            return $this->refuse('This is a service provider account. It opens and closes with its contract.');
        }

        return $this->option('restore') ? $this->restore($user) : $this->suspend($user);
    }

    private function suspend(User $user): int
    {
        $reason = Suspension::suspend($user, null);

        if ($reason === 'last_admin') {
            return $this->refuse('This is the only system administrator. Grant the role to someone else first.');
        }

        $this->info('The account is suspended: '.$user->email);

        return self::SUCCESS;
    }

    private function restore(User $user): int
    {
        if (! Suspension::restore($user, null)) {
            return $this->refuse('This account is not suspended.');
        }

        $this->info('The account is restored: '.$user->email);

        return self::SUCCESS;
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
