<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name_en', 'schedule_en', 'project_id', 'position', 'name', 'schedule', 'amount_halalas'])]
class ProjectPhase extends Model
{
    use Localized;

    public $timestamps = false;
}
