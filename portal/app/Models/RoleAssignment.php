<?php

namespace App\Models;

use App\Enums\PortalSystem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'system', 'role'])]
class RoleAssignment extends Model
{
    protected function casts(): array
    {
        return ['system' => PortalSystem::class];
    }
}
