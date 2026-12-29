<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordResetMail extends Mailable
{
    public function __construct(public readonly string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('portal.mail.reset_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.message', text: 'mail.message-text', with: [
            'title' => __('portal.mail.reset_subject'),
            'lines' => [__('portal.mail.reset_line', ['minutes' => config('portal.reset_minutes')])],
            'code' => null,
            'actionUrl' => $this->url,
            'actionLabel' => __('portal.mail.reset_action'),
            'footer' => __('portal.mail.ignore'),
        ]);
    }
}
