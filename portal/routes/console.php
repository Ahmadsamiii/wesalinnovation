<?php

use App\Models\AuditLog;
use Illuminate\Support\Facades\Schedule;

// الحذف من الاستعلام لا من النموذج: السجل لا يُعدَّل ولا يُحذف قيد منه منفردًا.
Schedule::call(fn () => AuditLog::where('created_at', '<', now()->subDays(config('portal.audit_days')))->delete())
    ->name('prune-audit')
    ->daily();
