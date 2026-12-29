<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name_en', 'description_en', 'project_id', 'project_phase_id', 'code', 'name', 'description', 'amount_halalas', 'status'])]
class ProjectTask extends Model
{
    use Localized;
}
