<?php

namespace App\Support\Pdf;

use InvalidArgumentException;

/** في النص حرف لا يستطيع الملف رسمه. يتوقف الإصدار، فلا يصدر عقد ناقص حرفًا دون علم أحد. */
class UnsupportedText extends InvalidArgumentException
{
    /** @param list<string> $characters */
    public function __construct(public readonly array $characters)
    {
        $codes = array_map(fn (string $char) => sprintf('U+%04X', mb_ord($char)), $characters);

        parent::__construct('The contract PDF cannot draw: '.implode(', ', $codes));
    }
}
