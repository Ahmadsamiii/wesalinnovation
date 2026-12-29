<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['project_id', 'project_deliverable_id', 'project_task_id', 'user_id', 'body', 'internal'])]
class ProjectComment extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['internal' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
