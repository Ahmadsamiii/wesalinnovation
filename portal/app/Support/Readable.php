<?php

namespace App\Support;

/** الإنجليزية بلا حرف عربي: ما كُتب بالعربية وحدها لا يظهر فيها. */
class Readable
{
    public static function text(?string $value): ?string
    {
        return app()->getLocale() === 'en' && preg_match('/\p{Arabic}/u', (string) $value) === 1 ? null : $value;
    }
}
