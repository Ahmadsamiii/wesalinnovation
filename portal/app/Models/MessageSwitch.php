<?php

namespace App\Models;

use App\Enums\MessageChannel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** مفتاح إرسال قالب أو قناة. لا سطر له: يعمل. */
#[Fillable(['channel', 'template', 'is_on', 'updated_by'])]
class MessageSwitch extends Model
{
    /** مفتاح القناة كلها. */
    public const EVERY = '*';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['channel' => MessageChannel::class, 'is_on' => 'boolean'];
    }
}
