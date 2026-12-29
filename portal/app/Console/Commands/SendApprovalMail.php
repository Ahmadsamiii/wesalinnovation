<?php

namespace App\Console\Commands;

use App\Models\OfferApproval;
use App\Support\Intake\ApprovalNotices;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('portal:approval-mail')]
#[Description('يعيد إرسال بريد مالك المشروع الذي لم يصل، ثلاث مرات بعد الأولى')]
class SendApprovalMail extends Command
{
    public function handle(): int
    {
        OfferApproval::whereNotNull('user_id')
            ->whereNull('mail_sent_at')
            ->where('mail_attempts', '<', config('intake.mail_attempts'))
            // ما وصل للتو يرسله طلب الاستقبال نفسه.
            ->where('created_at', '<=', now()->subMinute())
            ->with(['project', 'user'])
            ->each(fn (OfferApproval $approval) => ApprovalNotices::owner($approval));

        return self::SUCCESS;
    }
}
