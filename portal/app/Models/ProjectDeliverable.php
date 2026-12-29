<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name_en', 'project_id', 'project_phase_id', 'name', 'status'])]
class ProjectDeliverable extends Model
{
    use Localized;
}
