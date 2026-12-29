<?php

namespace App\Console\Commands;

use App\Models\OfferApproval;
use App\Support\Intake\ApprovalNotices;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('portal:approval-mail')]
#[Description('يعيد ما لم يصل من تنبيه المدير وبريد المالك (ثلاث مرات بعد الأولى)')]
class SendApprovalMail extends Command
{
    public function handle(): int
    {
        OfferApproval::query()
            // ما وصل للتو يرسله طلب الاستقبال نفسه. وبعد ثلاثة أيام يتوقف التكرار.
            ->whereBetween('created_at', [now()->subDays(3), now()->subMinute()])
            ->where(fn ($query) => $query->whereNull('manager_notified_at')
                ->orWhere(fn ($query) => $query->whereNotNull('user_id')->whereNull('mail_sent_at')->whereNull('failure_notified_at')))
            ->with(['project', 'user'])
            ->each(fn (OfferApproval $approval) => ApprovalNotices::send($approval));

        return self::SUCCESS;
    }
}
