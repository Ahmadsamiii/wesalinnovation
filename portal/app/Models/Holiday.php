<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['date', 'name'])]
class Holiday extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'date';

    protected $keyType = 'string';
}
