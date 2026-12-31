<?php

namespace App\Mail;

use App\Enums\PortalSystem;
use App\Models\RoleAssignment;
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

    /** المدير التنفيذي تُذكر صفته بصيغة صاحبها، إن مُنح منصبه قبل إرسال الدعوة. */
    private function about(): string
    {
        $ceo = RoleAssignment::where(['user_id' => $this->user->id, 'system' => PortalSystem::Management, 'role' => 'ceo'])->exists();

        return match (true) {
            $this->user->isClient() => __('portal.mail.client_invited'),
            $this->user->isProvider() => __('portal.mail.provider_invited'),
            $ceo => __('portal.mail.ceo_invited', ['as' => __('contract_mail.as.'.($this->user->gender?->look() ?? 'x'))]),
            default => __('portal.mail.staff_invited'),
        };
    }

    protected function body(): array
    {
        return [
            'title' => __('portal.mail.invite_subject'),
            'lines' => [$this->about()],
            'facts' => [[__('portal.mail.username'), $this->user->email]],
            'after' => [__('portal.mail.invite_line', ['hours' => config('portal.invite_hours')])],
            'actionUrl' => $this->url,
            'actionLabel' => __('portal.mail.invite_action'),
            'footer' => __('portal.mail.ignore'),
        ];
    }
}
