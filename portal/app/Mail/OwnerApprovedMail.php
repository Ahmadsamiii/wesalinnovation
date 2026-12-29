<?php

namespace App\Mail;

use App\Models\OfferApproval;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/** بريد مالك المشروع فور الاعتماد. اسم المستخدم وزر التفعيل، ولا كلمة مرور. */
class OwnerApprovedMail extends Mailable
{
    public function __construct(public readonly OfferApproval $approval, public readonly ?string $activationUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address(config('intake.reply_to'))],
            subject: __('projects.mail.subject', ['project' => $this->approval->project->displayName()]),
        );
    }

    public function content(): Content
    {
        $project = $this->approval->project;
        $date = $this->approval->approved_at->timezone('Asia/Riyadh')->locale(app()->getLocale())->isoFormat('D MMMM YYYY');

        return new Content(view: 'mail.message', text: 'mail.message-text', with: [
            'title' => __('projects.mail.subject', ['project' => $project->displayName()]),
            'lines' => [
                __('projects.mail.salam'),
                __('projects.mail.welcome', ['name' => Str::before($this->approval->approver_name, ' ')]),
                __('projects.mail.approved', ['project' => $project->displayName()]),
                __('projects.mail.ref', ['ref' => $this->approval->ref]),
                __('projects.mail.date', ['date' => $date]),
                __('projects.mail.total', ['amount' => number_format($project->total_halalas / 100)]),
                __('projects.mail.duration', ['days' => $project->duration_days]),
                __('projects.mail.system', ['url' => route('home')]),
                __('projects.mail.username', ['email' => $this->approval->user->email]),
                __('projects.mail.abilities'),
                __('projects.mail.next'),
                __('projects.mail.manager', ['name' => $project->text('manager_name'), 'phone' => $project->manager_phone]),
            ],
            'code' => null,
            'actionUrl' => $this->activationUrl ?? route('login'),
            'actionLabel' => __($this->activationUrl ? 'projects.mail.activate' : 'projects.mail.enter'),
            'note' => $this->activationUrl ? __('projects.mail.link_life', ['hours' => config('portal.invite_hours')]) : null,
            'secondUrl' => $this->approval->document_url,
            'secondLabel' => __('projects.mail.document'),
            'footer' => __('portal.company'),
        ]);
    }
}
