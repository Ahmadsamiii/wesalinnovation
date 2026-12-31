<?php

namespace App\Enums;

/** قنوات الرسائل في «قوالب الرسائل». لكل قناة نصوصها ومفتاح تشغيلها. */
enum MessageChannel: string
{
    case Mail = 'mail';
    case Notice = 'notice';
    case Sms = 'sms';
    case Whatsapp = 'whatsapp';

    /** القناة المربوطة وحدها ترسل. */
    public function isConnected(): bool
    {
        return $this === self::Mail || $this === self::Notice;
    }
}
