<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** تذكير أُرسل عن موعد في مرحلة معينة. وجوده يمنع تكراره. */
#[Fillable(['duty_occurrence_id', 'stage'])]
class DutyReminder extends Model
{
    public const UPDATED_AT = null;
}
