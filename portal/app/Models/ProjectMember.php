<?php

namespace App\Models;

use App\Enums\MemberRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['invited_by', 'stopped_by', 'project_id', 'user_id', 'role', 'stopped_at', 'invited_name'])]
class ProjectMember extends Model
{
    protected function casts(): array
    {
        return ['role' => MemberRole::class, 'stopped_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
