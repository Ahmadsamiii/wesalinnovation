<?php

namespace App\Support;

use App\Enums\MessageChannel;
use App\Mail\PortalMail;
use App\Models\User;
use App\Support\Notices\Notices;
use App\Support\Templates\Catalog;
use App\Support\Templates\GeneralTemplate;
use App\Support\Templates\MessageRef;
use App\Support\Templates\Overrides;
use App\Support\Templates\Switches;
use Closure;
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
    private const ALONE = ['cc' => [], 'bcc' => []];

    public static function send(string $to, Mailable $mail, string $locale, ?int $userId = null): bool
    {
        Notices::keep($mail, $userId);

        // الموقوف من «قوالب الرسائل» يُعد مُرسلًا، فلا تعيده مهام المحاولة. ويبقى إشعاره.
        if (self::isStopped($mail)) {
            return true;
        }

        $copies = self::copies($to, $mail);
        $send = fn (array $cc, array $bcc) => Mail::to($to)->cc($cc)->bcc($bcc)->locale($locale)->send(clone $mail);
        $about = ['user' => $userId, 'mail' => $mail::class];

        // خادم البريد يرفض الرسالة كلها إن رفض عنوان النسخة، فتُعاد لصاحبها وحده.
        return self::attempt(fn () => $send($copies['cc'], $copies['bcc']), $about + ['copied' => $copies !== self::ALONE])
            || ($copies !== self::ALONE && self::attempt(fn () => $send([], []), $about + ['copied' => false]));
    }

    /** ما فيه رمز أو رابط حساب لا يتوقف، ولو أُوقف قالبه. */
    private static function isStopped(Mailable $mail): bool
    {
        return $mail instanceof PortalMail && $mail->copied() && ! Switches::sends(MessageChannel::Mail, $mail->template());
    }

    /**
     * @param  Closure(): mixed  $send
     * @param  array<string, mixed>  $about
     */
    private static function attempt(Closure $send, array $about): bool
    {
        try {
            $send();

            return true;
        } catch (Throwable $error) {
            Log::warning('Mail failed', $about + ['error' => $error::class]);

            return false;
        }
    }

    /**
     * نسخة لمتابع رسائل الشركة ولعناوين قالبها، ما لم تكن الرسالة له أو فيها ما يفتح حساب غيره.
     *
     * @return array{cc: list<string>, bcc: list<string>}
     */
    private static function copies(string $to, Mailable $mail): array
    {
        if (! $mail instanceof PortalMail || ! $mail->copied()) {
            return self::ALONE;
        }

        $template = $mail->template();
        $own = $template === null || Catalog::isLocked($template) ? [] : Overrides::of(new MessageRef(MessageChannel::Mail, $template));
        $others = fn (array $emails): array => array_values(array_filter(array_unique($emails), fn (string $email): bool => ! self::reaches($email, $to)));
        $cc = $others([...GeneralTemplate::copies(), ...$own['cc'] ?? []]);

        return ['cc' => $cc, 'bcc' => array_values(array_diff($others($own['bcc'] ?? []), $cc))];
    }

    /** هل تصل الرسالة إلى صاحب هذا البريد أصلًا؟ */
    private static function reaches(string $email, string $to): bool
    {
        $own = [mb_strtolower($email), mb_strtolower((string) User::where('email', $email)->first()?->inbox())];

        return in_array(mb_strtolower($to), $own, true);
    }
}
