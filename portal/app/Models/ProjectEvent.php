<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['project_id', 'user_id', 'type', 'meta'])]
class ProjectEvent extends Model
{
    public const UPDATED_AT = null;

    /** سجل المشروع يُكتب ولا يُعدَّل ولا يُحذف. */
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Project events cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Project events cannot be deleted.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }
}
