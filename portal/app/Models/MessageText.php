<?php

namespace App\Models;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Models\Concerns\OfMessage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** المنشور من تعديلات نسخة واحدة من قالب: ما اختلف عن الأصل وحده. */
#[Fillable(['channel', 'template', 'variant', 'content', 'version', 'updated_by'])]
class MessageText extends Model
{
    use OfMessage;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['channel' => MessageChannel::class, 'variant' => MessageVariant::class, 'content' => 'array', 'version' => 'integer'];
    }
}
