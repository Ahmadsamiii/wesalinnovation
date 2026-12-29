<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['gate_code', 'condition_en', 'project_id', 'amount_halalas', 'condition', 'status'])]
class ProjectPayment extends Model
{
    use Localized;
}
