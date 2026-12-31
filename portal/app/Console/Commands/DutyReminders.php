<?php

namespace App\Console\Commands;

use App\Support\Duties\DutyPlanner;
use App\Support\Duties\DutyReminders as Reminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('portal:duty-reminders')]
#[Description('ينشئ مواعيد الالتزامات النظامية من بيانات الشركة، ويذكّر مسؤوليها قبل مواعيدها وعند تأخرها')]
class DutyReminders extends Command
{
    public function handle(): int
    {
        // المواعيد أولًا: ما أُنشئ اليوم يُنظر في تذكيره اليوم.
        DutyPlanner::sync();
        $this->components->info('Duty reminders sent: '.Reminders::run());

        return self::SUCCESS;
    }
}
