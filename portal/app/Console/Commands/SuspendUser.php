<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\LinkPurpose;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\Audit;
use App\Support\SignIn;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** لمن ترك العمل: بريد البوابة يصل إلى بريده الشخصي، فإغلاق بريد الشركة لا يكفي. */
#[Signature('portal:suspend {email : بريد الدخول} {--restore : إعادة الحساب الموقوف}')]
#[Description('يوقف حسابًا فلا يدخل ولا تصله رسائل، أو يعيده')]
class SuspendUser extends Command
{
    public function handle(): int
    {
        $user = User::where('email', Str::lower((string) $this->argument('email')))->first();

        if ($user === null) {
            $this->error('No account with this email.');

            return self::FAILURE;
        }

        // المالك يوقَف ويعاد من شاشة أشخاص المشروع، فلا يتعارض أمران على حساب واحد.
        if ($user->isClient()) {
            $this->error('This is a client account. Stop it from the project people screen.');

            return self::FAILURE;
        }

        return $this->option('restore') ? $this->restore($user) : $this->suspend($user);
    }

    private function suspend(User $user): int
    {
        $user->forceFill(['status' => UserStatus::Suspended])->save();
        AccountLinks::revoke($user, LinkPurpose::Invite);
        AccountLinks::revoke($user, LinkPurpose::Reset);
        SignIn::endAllSessions($user);
        Audit::record(AuditAction::AccountSuspended, $user, meta: ['by' => Audit::operator()]);
        $this->info('The account is suspended: '.$user->email);

        return self::SUCCESS;
    }

    private function restore(User $user): int
    {
        if ($user->status !== UserStatus::Suspended) {
            $this->error('This account is not suspended.');

            return self::FAILURE;
        }

        $status = $user->activated_at === null ? UserStatus::Invited : UserStatus::Active;
        $user->forceFill(['status' => $status])->save();
        Audit::record(AuditAction::AccountRestored, $user, meta: ['by' => Audit::operator()]);
        $this->info('The account is restored: '.$user->email);

        return self::SUCCESS;
    }
}
