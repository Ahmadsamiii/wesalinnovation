<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** دعوة الموظف الجديد على بريده الشخصي. لا تحمل كلمة مرور. */
class InvitationMail extends Mailable
{
    public function __construct(public readonly User $user, public readonly string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('portal.mail.invite_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.message', text: 'mail.message-text', with: [
            'title' => __('portal.mail.invite_subject'),
            'lines' => [
                __('portal.mail.hello', ['name' => $this->user->displayName()]),
                __($this->user->isClient() ? 'portal.mail.client_username' : 'portal.mail.invite_username', ['email' => $this->user->email]),
                __('portal.mail.invite_line', ['hours' => config('portal.invite_hours')]),
            ],
            'code' => null,
            'actionUrl' => $this->url,
            'actionLabel' => __('portal.mail.invite_action'),
            'footer' => __('portal.mail.ignore'),
        ]);
    }
}
