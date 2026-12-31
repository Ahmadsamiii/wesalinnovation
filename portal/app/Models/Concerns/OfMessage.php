<?php

namespace App\Models\Concerns;

use App\Support\Templates\MessageRef;
use Illuminate\Database\Eloquent\Builder;

/** سطر يخص نسخة واحدة من قالب في قناة. */
trait OfMessage
{
    /**
     * @return Builder<static>
     */
    public static function at(MessageRef $ref): Builder
    {
        return static::query()->where($ref->toArray());
    }

    public function ref(): MessageRef
    {
        return new MessageRef($this->channel, $this->template, $this->variant);
    }
}
