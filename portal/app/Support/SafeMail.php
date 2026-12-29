<?php

namespace App\Support;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** يرسل ولا يرمي: رد خادم البريد عند الرفض يحمل عنوان المستلم، فلا يُكتب في سجل الخادم. */
class SafeMail
{
    public static function send(string $to, Mailable $mail, string $locale, ?int $userId = null): bool
    {
        try {
            Mail::to($to)->locale($locale)->send($mail);

            return true;
        } catch (Throwable $error) {
            Log::warning('Mail failed', ['user' => $userId, 'mail' => $mail::class, 'error' => $error::class]);

            return false;
        }
    }
}
