<?php

namespace App\Support\Meetings;

/** قواعد اسم المدعو وبريده: يصلان إلى نص رسائل غير من كتبهما، فلا رموز تحكم ولا اتجاه ولا روابط. */
final class Guests
{
    /** @var list<string> */
    public const NAME = ['not_regex:/[\x00-\x1F\x7F<>\/@\\\\\x{200B}-\x{200F}\x{2028}-\x{202E}\x{2060}-\x{206F}\x{FEFF}]|:\/\/|[\p{L}\d]\.\p{L}{2,}/u'];

    public const EMAIL = 'regex:/\A[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+\z/';
}
