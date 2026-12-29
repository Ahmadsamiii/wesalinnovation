<?php

namespace App\Console\Commands;

use App\Support\Contracts\Reminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('portal:contract-reminders')]
#[Description('يذكّر من تنتظرهم العقود، رسالة واحدة لكل شخص، ولا يعمل في الإجازات')]
class ContractReminders extends Command
{
    public function handle(): int
    {
        Reminders::run();

        return self::SUCCESS;
    }
}
