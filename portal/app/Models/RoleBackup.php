<?php

namespace App\Models;

use App\Enums\PortalSystem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** من يقوم بالدور حين لا يكون له صاحب. */
#[Fillable(['system', 'role', 'user_id'])]
class RoleBackup extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['system' => PortalSystem::class];
    }
}
