<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class LoginCodeMail extends Mailable
{
    public function __construct(public readonly string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('portal.mail.code_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.message', text: 'mail.message-text', with: [
            'title' => __('portal.mail.code_subject'),
            'lines' => [__('portal.mail.code_line', ['minutes' => config('portal.code_minutes')])],
            'code' => $this->code,
            'actionUrl' => null,
            'actionLabel' => null,
            'footer' => __('portal.mail.ignore'),
        ]);
    }
}
