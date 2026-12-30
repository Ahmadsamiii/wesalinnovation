<?php

namespace App\Console\Commands;

use App\Support\Meetings\MeetingOffer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('portal:meeting-link {offer : رمز العرض}')]
#[Description('رابط تحديد موعد الاجتماع لجهة العرض')]
class MeetingLink extends Command
{
    public function handle(): int
    {
        if (MeetingOffer::find($this->argument('offer')) === null) {
            $this->error('Unknown offer, or its manager has no active portal account.');

            return self::FAILURE;
        }

        $this->line(MeetingOffer::url($this->argument('offer')));

        return self::SUCCESS;
    }
}
