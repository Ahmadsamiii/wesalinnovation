<?php

namespace App\Models;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Models\Concerns\OfMessage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سطر في سجل تعديلات القوالب: نشر، أو استعادة، أو إيقاف، أو تشغيل. */
#[Fillable(['channel', 'template', 'variant', 'action', 'before', 'after', 'version', 'user_id'])]
class MessageChange extends Model
{
    use OfMessage;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['channel' => MessageChannel::class, 'variant' => MessageVariant::class, 'before' => 'array', 'after' => 'array', 'version' => 'integer', 'created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** الإيقاف والتشغيل بلا نص يُستعاد. */
    public function hasText(): bool
    {
        return $this->version !== null;
    }
}
