<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** صيغة عقد مضافة، أو تعديل لصيغة أصلية من resources/contracts. */
#[Fillable(['slug', 'kind', 'locale', 'name', 'document', 'updated_by'])]
class ContractTemplate extends Model
{
    protected function casts(): array
    {
        return ['document' => 'array'];
    }
}
