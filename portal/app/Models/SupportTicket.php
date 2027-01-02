<?php

namespace App\Models;

use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** طلب دعم من صاحب حساب: تعديل بياناته أو مشكلة في دخوله أو صلاحياته. */
#[Fillable(['user_id', 'category', 'topic', 'subject', 'body', 'status', 'last_reply_at', 'closed_at'])]
class SupportTicket extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['category' => TicketCategory::class, 'status' => TicketStatus::class, 'last_reply_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<SupportReply, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(SupportReply::class)->orderBy('id');
    }

    /** رقم يقرؤه صاحب الطلب ويذكره للدعم. */
    public function reference(): string
    {
        return 'WS-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** العنوان الذي كتبه صاحب الطلب، وإلا اسم النوع بلغة الصفحة. */
    public function title(?string $locale = null): string
    {
        return $this->subject ?: trans('support.category.'.$this->category->value.'.name', [], $locale);
    }

    public function isClosed(): bool
    {
        return $this->status === TicketStatus::Closed;
    }
}
