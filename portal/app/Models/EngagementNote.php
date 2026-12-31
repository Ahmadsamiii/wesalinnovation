<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ما كُتب عند إعادة العقد أو إلغائه أو إنهائه، ومعه صفة كاتبه والنسخة التي قرأها. */
#[Fillable(['engagement_id', 'engagement_version_id', 'author_id', 'role', 'kind', 'body', 'created_at'])]
#[Hidden(['body'])]
class EngagementNote extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
