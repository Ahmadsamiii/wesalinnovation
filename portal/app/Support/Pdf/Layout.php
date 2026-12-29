<?php

namespace App\Support\Pdf;

/** ما تحتاجه كل كتلة لتصف نفسها: كاتب النص وعرض العمود. */
readonly class Layout
{
    public function __construct(public Typesetter $type, public float $width) {}
}
