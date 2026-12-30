<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** بيانات الجهة والمفوّض بالتوقيع كما أرسلها مالك المشروع. */
#[Fillable(['contract_id', 'status', 'entity_name', 'license', 'address', 'signatory_name', 'signatory_title', 'signatory_email', 'signatory_phone', 'auth_type', 'auth_number', 'auth_date', 'auth_path', 'auth_name', 'seal_path', 'same_person', 'rep_name', 'rep_email', 'rep_phone', 'note', 'sent_by', 'sent_at'])]
class ContractDetails extends Model
{
    protected $attributes = ['status' => 'draft', 'same_person' => false];

    protected function casts(): array
    {
        return ['auth_date' => 'date', 'same_person' => 'boolean', 'sent_at' => 'datetime'];
    }

    /** وصلت إلى الشركة ولم تُعد إلى العميل. */
    public function isSent(): bool
    {
        return in_array($this->status, ['sent', 'change_requested'], true);
    }
}
