<?php

namespace App\Console\Commands;

use App\Support\Meetings\Reminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('portal:meeting-reminders')]
#[Description('يذكّر الجهة ومن دعتهم باجتماع الانطلاق: صباح يومه، وقبل بدئه بساعة تقريبًا')]
class MeetingReminders extends Command
{
    public function handle(): int
    {
        $this->components->info('Meeting reminders sent: '.Reminders::run());

        return self::SUCCESS;
    }
}
