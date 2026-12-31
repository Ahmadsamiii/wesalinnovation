<?php

use App\Models\AuditLog;
use App\Models\Meeting;
use App\Models\MeetingHours;
use App\Support\Notices\Notices;
use Illuminate\Support\Facades\Schedule;

// الحذف من الاستعلام لا من النموذج: السجل لا يُعدَّل ولا يُحذف قيد منه منفردًا.
// بريد الاعتماد الذي لم يصل يُعاد كل دقيقة حتى تنفد محاولاته.
Schedule::command('portal:approval-mail')->everyMinute()->withoutOverlapping(10);

Schedule::call(fn () => AuditLog::where('created_at', '<', now()->subDays(config('portal.audit_days')))->delete())
    ->name('prune-audit')
    ->daily();

Schedule::call(fn () => Notices::prune())
    ->name('prune-notices')
    ->daily();

Schedule::call(function (): void {
    Meeting::where('starts_at', '<', now()->subDays(config('portal.meeting.keep_days')))->delete();
    MeetingHours::where('day', '!=', MeetingHours::USUAL)->where('day', '<', now('Asia/Riyadh')->toDateString())->delete();
})->name('prune-meetings')->daily();

// تذكير اجتماع الانطلاق: صباح يومه وقبله بساعة تقريبًا.
Schedule::command('portal:meeting-reminders')->everyFiveMinutes()->withoutOverlapping(10);

Schedule::command('portal:gates')->hourly()->withoutOverlapping(30);

Schedule::command('portal:contract-reminders')->dailyAt('10:00')->timezone('Asia/Riyadh')->withoutOverlapping(60);

Schedule::command('portal:engagement-reminders')->dailyAt('10:05')->timezone('Asia/Riyadh')->withoutOverlapping(60);
// مواعيد الالتزامات النظامية وتذكيراتها: يوميًا بعد تذكير العقود.
Schedule::command('portal:duty-reminders')->dailyAt('10:10')->timezone('Asia/Riyadh')->withoutOverlapping(60);
