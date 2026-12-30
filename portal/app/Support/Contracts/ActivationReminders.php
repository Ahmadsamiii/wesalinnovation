<?php

namespace App\Support\Contracts;

use App\Enums\LinkPurpose;
use App\Enums\UserStatus;
use App\Models\AccountLink;
use App\Models\Contract;
use App\Models\User;
use App\Support\Projects\WorkingDays;
use App\Support\SafeMail;
use Carbon\CarbonImmutable;

/**
 * تذكير مالك المشروع بتفعيل حسابه، والعقد ينتظر بيانات يكتبها منه. لكل شخص عدد محدود من الرسائل
 * مهما تعددت عقوده، ولكل منها نصها، وتتوقف بالتفعيل. وبعدها يصل مدير المشروع خبر التأخر.
 */
class ActivationReminders
{
    public static function run(CarbonImmutable $today): void
    {
        $told = [];

        foreach (Contract::where('step', 'details')->with(ContractAccess::PEOPLE)->orderBy('id')->get() as $contract) {
            foreach (ContractAccess::owners($contract)->filter(self::awaits(...)) as $user) {
                if (! isset($told[$user->id]) && self::isDue($user, $today)) {
                    self::send($contract, $user);
                }

                $told[$user->id] = true;
            }
        }
    }

    /** مالك لم يفعّل حسابه: له هذا التذكير وحده، لا تذكير البيانات. */
    public static function awaits(User $user): bool
    {
        return $user->isClient() && $user->status === UserStatus::Invited;
    }

    /** يُعد من آخر رابط وصله، فلا يصله تذكير بعد دعوة أو رابط طلبه اليوم. */
    private static function isDue(User $user, CarbonImmutable $today): bool
    {
        if ($user->activation_reminders >= config('contracts.activation_reminders')) {
            return false;
        }

        $last = AccountLink::where('user_id', $user->id)->where('purpose', LinkPurpose::Invite)->latest('id')->first()?->created_at ?? $user->created_at;
        $every = config($user->activation_reminders === 0 ? 'contracts.activation_first_days' : 'contracts.client_reminder_days');

        return WorkingDays::count(CarbonImmutable::parse($last->copy()->timezone('Asia/Riyadh')->toDateString())->addDay(), $today) >= $every;
    }

    private static function send(Contract $contract, User $user): void
    {
        $mail = ContractMails::mail($contract, 'r_activate_'.($user->activation_reminders + 1), $user);

        if (SafeMail::send($user->inbox(), $mail, $user->locale ?: 'ar', $user->id)) {
            $user->increment('activation_reminders');
        }
    }
}
