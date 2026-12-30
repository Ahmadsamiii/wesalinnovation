<?php

namespace App\Support;

use App\Mail\PortalMail;
use App\Models\User;
use App\Support\Notices\Notices;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * يرسل ولا يرمي: رد خادم البريد عند الرفض يحمل عنوان المستلم، فلا يُكتب في سجل الخادم.
 * كل بريد البوابة يمر من هنا، فمنه يُكتب إشعار المستلم أيضًا قبل الإرسال.
 */
class SafeMail
{
    public static function send(string $to, Mailable $mail, string $locale, ?int $userId = null): bool
    {
        Notices::keep($mail, $userId);
        $copy = self::copy($to, $mail);

        // خادم البريد يرفض الرسالة كلها إن رفض عنوان النسخة، فتُعاد لصاحبها وحده.
        return self::attempt($to, $copy, $mail, $locale, $userId)
            || ($copy !== [] && self::attempt($to, [], $mail, $locale, $userId));
    }

    /**
     * @param  list<string>  $copy
     */
    private static function attempt(string $to, array $copy, Mailable $mail, string $locale, ?int $userId): bool
    {
        try {
            // الإرسال يكتب العناوين في الرسالة، فتُرسل نسخة منها لتبقى صالحة للإعادة.
            Mail::to($to)->cc($copy)->locale($locale)->send(clone $mail);

            return true;
        } catch (Throwable $error) {
            Log::warning('Mail failed', ['user' => $userId, 'mail' => $mail::class, 'copied' => $copy !== [], 'error' => $error::class]);

            return false;
        }
    }

    /**
     * نسخة لمتابع رسائل الشركة، ما لم تكن الرسالة له أو فيها ما يفتح حساب غيره.
     *
     * @return list<string>
     */
    private static function copy(string $to, Mailable $mail): array
    {
        $copy = config('portal.copy_to');

        if (blank($copy) || ! $mail instanceof PortalMail || ! $mail->copied()) {
            return [];
        }

        $own = [mb_strtolower($copy), mb_strtolower((string) User::where('email', $copy)->first()?->inbox())];

        return in_array(mb_strtolower($to), $own, true) ? [] : [$copy];
    }
}
