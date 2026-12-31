<?php

namespace App\Console\Commands;

use App\Support\Engagements\EngagementAccounts;
use App\Support\Engagements\EngagementReminders as Reminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('portal:engagement-reminders')]
#[Description('يذكّر بعقود الخدمات المتوقفة، وينبّه إلى قرب نهاية النافذ منها، ويغلق وصول من انتهى عقده')]
class EngagementReminders extends Command
{
    public function handle(): int
    {
        // الإغلاق أولًا: لا يؤخره بريد متعذر.
        EngagementAccounts::expire();
        Reminders::run();

        return self::SUCCESS;
    }
}
