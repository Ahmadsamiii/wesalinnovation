<?php

namespace App\Support;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Str;

class Audit
{
    /** من نفّذ أمرًا من الطرفية: حساب نظام التشغيل، إذ لا مستخدم داخلًا هناك. */
    public static function operator(): ?string
    {
        $account = function_exists('posix_geteuid') ? posix_getpwuid(posix_geteuid()) : false;

        return $account['name'] ?? (getenv('USERNAME') ?: null);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function record(AuditAction $action, ?User $user = null, ?string $email = null, array $meta = []): void
    {
        AuditLog::create([
            'user_id' => $user?->id,
            'action' => $action,
            'email' => $email ?? $user?->email,
            'ip_address' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 500, ''),
            'meta' => $meta ?: null,
        ]);
    }
}
