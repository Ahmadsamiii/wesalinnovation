<?php

namespace App\Support\Templates;

/** حقل يُعدَّل في قالب: نوعه وحده. */
final class Field
{
    /**
     * @param  'line'|'text'|'facts'|'switch'|'emails'|'email'|'url'|'phone'  $type
     */
    public function __construct(
        public readonly string $name, public readonly string $type, public readonly int $max = 0, public readonly bool $required = false,
    ) {}
}
