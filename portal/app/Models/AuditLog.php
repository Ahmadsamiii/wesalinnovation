<?php

namespace App\Models;

use App\Enums\AuditAction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

#[Fillable(['user_id', 'action', 'email', 'ip_address', 'user_agent', 'meta'])]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /** السجل يُكتب ولا يُعدَّل ولا يُحذف. */
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['action' => AuditAction::class, 'meta' => 'array'];
    }
}
