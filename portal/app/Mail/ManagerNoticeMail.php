<?php

namespace App\Mail;

use App\Models\OfferApproval;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** تنبيه مدير المشروع: اعتماد جديد، أو اعتماد ثانٍ، أو تعذّر بريد المالك. */
class ManagerNoticeMail extends Mailable
{
    public function __construct(public readonly OfferApproval $approval, public readonly string $event) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title());
    }

    /** اعتماد لم يُربط صاحبه بحساب هو اعتماد للمشروع، والسبب في آخر الرسالة. */
    private function title(): string
    {
        $key = in_array($this->event, ['second', 'mail_failed'], true) ? $this->event : 'approved';

        return __('projects.notice.'.$key, ['project' => $this->approval->project->displayName()]);
    }

    public function content(): Content
    {
        $title = $this->title();

        return new Content(view: 'mail.message', text: 'mail.message-text', with: [
            'title' => $title,
            'lines' => [
                __('projects.notice.approver', ['name' => $this->approval->approver_name]),
                __('projects.notice.email', ['email' => $this->approval->approver_email]),
                __('projects.notice.phone', ['phone' => $this->approval->approver_phone]),
                __('projects.mail.ref', ['ref' => $this->approval->ref]),
                __($this->event === 'approved' || $this->event === 'mail_failed' ? 'projects.notice.check' : 'projects.notice.why.'.$this->event),
            ],
            'code' => null,
            'actionUrl' => route('projects.people', $this->approval->project_id),
            'actionLabel' => __('projects.notice.action'),
            'footer' => __('portal.company'),
        ]);
    }
}
