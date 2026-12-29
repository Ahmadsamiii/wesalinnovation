<?php

namespace App\Mail;

use App\Models\OfferApproval;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Envelope;

/** بريد مالك المشروع فور الاعتماد. اسم المستخدم وزر التفعيل، ولا كلمة مرور. */
class OwnerApprovedMail extends PortalMail
{
    public function __construct(public readonly OfferApproval $approval, public readonly ?string $activationUrl)
    {
        if ($approval->user !== null) {
            $this->greet($approval->user);
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address(config('intake.reply_to'))],
            subject: __('projects.mail.subject', ['project' => $this->approval->project->displayName()]),
        );
    }

    protected function body(): array
    {
        $project = $this->approval->project;

        return [
            'title' => __('projects.mail.subject', ['project' => $project->displayName()]),
            'lines' => [__('projects.mail.approved', ['project' => $project->displayName()]), __('projects.mail.details')],
            'facts' => $this->facts(),
            'after' => [__('projects.mail.abilities'), __('projects.mail.next')],
            'actionUrl' => $this->activationUrl ?? route('login'),
            'actionLabel' => __($this->activationUrl ? 'projects.mail.activate' : 'projects.mail.enter'),
            'note' => $this->activationUrl ? __('projects.mail.link_life', ['hours' => config('portal.invite_hours')]) : null,
            'secondUrl' => $this->approval->document_url,
            'secondLabel' => __('projects.mail.document'),
        ];
    }

    /**
     * @return list<array{string, string}>
     */
    private function facts(): array
    {
        $project = $this->approval->project;
        $date = $this->approval->approved_at->timezone('Asia/Riyadh')->locale(app()->getLocale())->isoFormat('D MMMM YYYY');

        return [
            [__('projects.mail.ref'), $this->approval->ref],
            [__('projects.mail.date'), $date],
            [__('projects.mail.total'), __('projects.mail.amount', ['amount' => number_format($project->total_halalas / 100)])],
            [__('projects.mail.duration'), __('projects.mail.days', ['days' => $project->duration_days])],
            [__('projects.mail.manager'), $project->text('manager_name')],
            [__('projects.mail.manager_phone'), $project->manager_phone],
            [__('projects.mail.system'), route('home')],
            [__('projects.mail.username'), $this->approval->user->email],
            [__('projects.mail.role'), __('projects.mail.owner')],
        ];
    }
}
