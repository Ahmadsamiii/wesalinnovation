<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailables\Envelope;

/** دعوة الموظف الجديد على بريده الشخصي. لا تحمل كلمة مرور. */
class InvitationMail extends PortalMail
{
    public function __construct(public readonly User $user, public readonly string $url)
    {
        $this->greet($user);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('portal.mail.invite_subject'));
    }

    public function copied(): bool
    {
        return false;
    }

    protected function body(): array
    {
        return [
            'title' => __('portal.mail.invite_subject'),
            'lines' => [
                __($this->user->isClient() ? 'portal.mail.client_invited' : 'portal.mail.staff_invited'),
                __('portal.mail.invited_next'),
            ],
            'facts' => [[__('portal.mail.username'), $this->user->email]],
            'after' => [__('portal.mail.invite_line', ['hours' => config('portal.invite_hours')])],
            'actionUrl' => $this->url,
            'actionLabel' => __('portal.mail.invite_action'),
            'footer' => __('portal.mail.ignore'),
        ];
    }
}
