<?php

namespace App\Support\Templates;

use App\Models\User;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** رسالة التجربة: كما تظهر في المعاينة، إلى بريد من طلبها وحده. لا نسخة منها ولا إشعار. */
final class TestMail
{
    public static function send(User $user, MessageRef $ref): bool
    {
        $mail = Preview::mail($user, $ref);
        $subject = __('template_editor.test.subject', ['subject' => $mail['subject']], $ref->variant->locale());

        try {
            Mail::send([], [], function (Message $message) use ($user, $mail, $subject): void {
                // البريد الذي تصله رموز الدخول، وأثبته صاحبه عند التفعيل.
                $message->to($user->inbox())->from(config('mail.from.address'), $mail['sender'])->subject($subject);
                $message->getSymfonyMessage()->html($mail['html'])->text($mail['text'])->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');
            });

            return true;
        } catch (Throwable $error) {
            // رد خادم البريد يحمل عنوان المستلم، فلا يُكتب في السجل.
            Log::warning('Mail failed', ['user' => $user->id, 'mail' => self::class, 'error' => $error::class]);

            return false;
        }
    }
}
