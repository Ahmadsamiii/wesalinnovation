<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** نسخة من نص العقد. تُعدَّل قبل إرسالها، وتبقى كما هي بعده. */
#[Fillable(['contract_id', 'number', 'document', 'values', 'slots', 'sent_at', 'shared_at', 'created_by'])]
class ContractVersion extends Model
{
    protected function casts(): array
    {
        return ['document' => 'array', 'values' => 'array', 'slots' => 'array', 'sent_at' => 'datetime', 'shared_at' => 'datetime'];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** رقمها عند العميل: لا تُحسب النسخ التي لم تصله. */
    public function sharedNumber(): int
    {
        return self::where('contract_id', $this->contract_id)->whereNotNull('shared_at')->where('number', '<=', $this->number)->count();
    }
}
