<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** نص عقد أُرسل. لا يتغير بعد إرساله، وكل إرسال بعد تعديل نسخة جديدة. */
#[Fillable(['engagement_id', 'number', 'document', 'created_by', 'created_at'])]
#[Hidden(['document'])]
class EngagementVersion extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Engagement versions cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Engagement versions cannot be deleted.'));
    }

    protected function casts(): array
    {
        return ['document' => 'encrypted:array', 'created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Engagement, $this>
     */
    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class);
    }
}
