<?php

namespace App\Support\Templates;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;

/** نسخة واحدة من قالب في قناة، كعقد بانتظار التوقيع في البريد بالعربية للمؤنث. */
final class MessageRef
{
    public function __construct(
        public readonly MessageChannel $channel, public readonly string $template, public readonly MessageVariant $variant = MessageVariant::All,
    ) {}

    public function with(MessageVariant $variant): self
    {
        return new self($this->channel, $this->template, $variant);
    }

    /**
     * @return array{channel: string, template: string, variant: string}
     */
    public function toArray(): array
    {
        return ['channel' => $this->channel->value, 'template' => $this->template, 'variant' => $this->variant->value];
    }
}
