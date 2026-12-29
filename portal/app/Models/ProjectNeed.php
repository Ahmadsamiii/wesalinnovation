<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name_en', 'project_id', 'position', 'name', 'done_at'])]
class ProjectNeed extends Model
{
    use Localized;
}
