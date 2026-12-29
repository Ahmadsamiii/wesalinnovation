<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ملاحظة على نص محدد من العقد. مواضعها بعدد الأحرف، ومعها النص نفسه ليُعاد ربطها به. */
#[Fillable(['contract_id', 'contract_version_id', 'author_id', 'author_role', 'kind', 'segments', 'body', 'sent_at', 'resolved_at', 'resolved_by', 'resolution'])]
class ContractNote extends Model
{
    protected function casts(): array
    {
        return ['segments' => 'array', 'sent_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
