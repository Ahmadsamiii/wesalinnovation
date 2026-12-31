<?php

namespace App\Support\Templates;

use RuntimeException;

/** لم يُنفّذ الأمر، ورسالته تُعرض كما هي. */
class PublishRefused extends RuntimeException
{
    /**
     * @param  list<array{ref: MessageRef, errors: array<string, string>}>  $problems  القوالب التي منعت النشر
     */
    public function __construct(string $message, public readonly array $problems = [])
    {
        parent::__construct($message);
    }
}
