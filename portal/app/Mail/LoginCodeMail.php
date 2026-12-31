<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Envelope;

class LoginCodeMail extends PortalMail
{
    public function __construct(public readonly string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('portal.mail.code_subject'));
    }

    public function template(): string
    {
        return 'account.code';
    }

    protected function words(): array
    {
        return ['minutes' => config('portal.code_minutes')];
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
            'title' => __('portal.mail.code_subject'),
            'lines' => [__('portal.mail.code_line', ['minutes' => config('portal.code_minutes')])],
            'code' => $this->code,
            'footer' => __('portal.mail.ignore'),
        ];
    }
}
