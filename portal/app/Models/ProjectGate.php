<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name_en', 'criteria_en', 'project_id', 'code', 'name', 'working_day', 'criteria', 'status'])]
class ProjectGate extends Model
{
    use Localized;
}
