<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['phase_position', 'opened_at', 'due_on', 'decided_at', 'reminded_at', 'last_reminded_at', 'notified_at', 'notified_to', 'notice_pending', 'name_en', 'criteria_en', 'project_id', 'code', 'name', 'working_day', 'criteria', 'status'])]
class ProjectGate extends Model
{
    use Localized;

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'due_on' => 'date', 'decided_at' => 'datetime', 'reminded_at' => 'datetime', 'last_reminded_at' => 'datetime', 'notified_at' => 'datetime', 'notice_pending' => 'boolean', 'notified_to' => 'array'];
    }
}
