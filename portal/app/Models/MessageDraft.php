<?php

namespace App\Models;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Models\Concerns\OfMessage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** تعديل محفوظ لم يُنشر، لصاحبه وحده، ومعه رقم النسخة المنشورة التي بُني عليها. */
#[Fillable(['user_id', 'channel', 'template', 'variant', 'content', 'base_version'])]
class MessageDraft extends Model
{
    use OfMessage;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['channel' => MessageChannel::class, 'variant' => MessageVariant::class, 'content' => 'array', 'base_version' => 'integer'];
    }
}
