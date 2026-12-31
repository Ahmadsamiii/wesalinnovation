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

    public function template(): string
    {
        return 'account.invite_'.match (true) {
            $this->user->isClient() => 'client',
            $this->user->isProvider() => 'provider',
            $this->isCeo() => 'ceo',
            default => 'staff',
        };
    }

    protected function words(): array
    {
        return ['as' => $this->capacity(), 'hours' => config('portal.invite_hours')];
    }

    private function isCeo(): bool
    {
        return RoleAssignment::where(['user_id' => $this->user->id, 'system' => PortalSystem::Management, 'role' => 'ceo'])->exists();
    }

    private function capacity(): string
    {
        return __('contract_mail.as.'.($this->user->gender?->look() ?? 'x'));
    }

    /** المدير التنفيذي تُذكر صفته بصيغة صاحبها، إن مُنح منصبه قبل إرسال الدعوة. */
    private function about(): string
    {
        return match ($this->template()) {
            'account.invite_client' => __('portal.mail.client_invited'),
            'account.invite_provider' => __('portal.mail.provider_invited'),
            'account.invite_ceo' => __('portal.mail.ceo_invited', ['as' => $this->capacity()]),
            default => __('portal.mail.staff_invited'),
        };
    }

    protected function body(): array
    {
        return [
            'title' => __('portal.mail.invite_subject'),
            'lines' => [$this->about()],
            'facts' => [[__('portal.mail.username'), $this->user->email, 'username']],
            'after' => [__('portal.mail.invite_line', ['hours' => config('portal.invite_hours')])],
            'actionUrl' => $this->url,
            'actionLabel' => __('portal.mail.invite_action'),
            'footer' => __('portal.mail.ignore'),
        ];
    }
}
