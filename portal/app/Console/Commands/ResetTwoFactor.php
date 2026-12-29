<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Models\User;
use App\Support\Audit;
use App\Support\SignIn;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** لمن فقد جواله ورموزه: يُستعمل بعد أن يتحقق قسم تقنية المعلومات من هويته. */
#[Signature('portal:reset-two-factor {email}')]
#[Description('يلغي طرق التحقق ورموزها لحساب، فيعيد إعدادها في دخوله القادم')]
class ResetTwoFactor extends Command
{
    public function handle(): int
    {
        $user = User::where('email', Str::lower((string) $this->argument('email')))->first();

        if ($user === null) {
            $this->error('No account with this email.');

            return self::FAILURE;
        }

        $user->backupCodes()->delete();
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_primary' => null,
            'two_factor_last_step' => null,
            'two_factor_setup_at' => null,
        ])->save();
        SignIn::endAllSessions($user);
        Audit::record(AuditAction::TwoFactorReset, $user);
        $this->info('Two-factor verification was reset for '.$user->email);

        return self::SUCCESS;
    }
}
