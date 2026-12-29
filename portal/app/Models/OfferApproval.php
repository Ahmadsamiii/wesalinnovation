<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ref', 'project_id', 'user_id', 'approver_name', 'approver_phone', 'approver_email', 'total_halalas', 'approved_at', 'document_url', 'documents', 'mail_sent_at', 'mail_attempts'])]
class OfferApproval extends Model
{
    /** يُقرأ السجل فور إنشائه لإرسال البريد. */
    protected $attributes = ['mail_attempts' => 0, 'mail_sent_at' => null];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'mail_sent_at' => 'datetime', 'documents' => 'array'];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
