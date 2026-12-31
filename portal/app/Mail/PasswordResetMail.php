<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Envelope;

class PasswordResetMail extends PortalMail
{
    public function __construct(public readonly string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('portal.mail.reset_subject'));
    }

    public function template(): string
    {
        return 'account.reset';
    }

    protected function words(): array
    {
        return ['minutes' => config('portal.reset_minutes')];
    }

    public function copied(): bool
    {
        return false;
    }

    protected function isFormal(): bool
    {
        return false;
    }

    protected function body(): array
    {
        return [
            'title' => __('portal.mail.reset_subject'),
            'lines' => [__('portal.mail.reset_line', ['minutes' => config('portal.reset_minutes')])],
            'actionUrl' => $this->url,
            'actionLabel' => __('portal.mail.reset_action'),
            'footer' => __('portal.mail.ignore'),
        ];
    }
}
