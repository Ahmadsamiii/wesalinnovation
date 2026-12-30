<?php

use App\Models\AuditLog;
use App\Models\Notice;
use Illuminate\Support\Facades\Schedule;

// الحذف من الاستعلام لا من النموذج: السجل لا يُعدَّل ولا يُحذف قيد منه منفردًا.
// بريد الاعتماد الذي لم يصل يُعاد كل دقيقة حتى تنفد محاولاته.
Schedule::command('portal:approval-mail')->everyMinute()->withoutOverlapping(10);

Schedule::call(fn () => AuditLog::where('created_at', '<', now()->subDays(config('portal.audit_days')))->delete())
    ->name('prune-audit')
    ->daily();

Schedule::call(fn () => Notice::where('created_at', '<', now()->subDays(config('portal.notice_days')))->delete())
    ->name('prune-notices')
    ->daily();

Schedule::command('portal:gates')->hourly()->withoutOverlapping(30);

Schedule::command('portal:contract-reminders')->dailyAt('10:00')->timezone('Asia/Riyadh')->withoutOverlapping(60);
