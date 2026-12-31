<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** بيان واحد من بيانات الشركة التي تُبنى عليها مواعيد الالتزامات. فارغ حتى يدخله مدير النظام. */
#[Fillable(['key', 'value', 'updated_by'])]
class DutyFact extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';
}
