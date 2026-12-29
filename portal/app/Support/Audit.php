<?php

namespace App\Support;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Str;

class Audit
{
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
