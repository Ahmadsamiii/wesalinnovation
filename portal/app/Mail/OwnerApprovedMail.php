<?php

namespace App\Mail;

use App\Models\OfferApproval;
use App\Models\Project;
use App\Support\Intake\ApprovalDocument;
use Illuminate\Mail\Attachment;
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
            subject: Project::tidy(__('projects.mail.subject', ['project' => $this->approval->project->displayName()])),
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $url = $this->approval->document_url;
        $pdf = $url === null ? null : ApprovalDocument::pdf($url);

        if ($pdf === null) {
            return [];
        }

        $name = __('projects.mail.document_file', ['ref' => $this->approval->ref]);

        return [Attachment::fromData(fn () => $pdf, $name)->withMime('application/pdf')];
    }

    public function copied(): bool
    {
        return $this->activationUrl === null;
    }

    public function notice(): array
    {
        $project = $this->approval->project;

        return [
            'kind' => 'project', 'project' => $project->id, 'title' => Project::tidy(__('projects.mail.subject', ['project' => $project->displayName()])),
            'place' => $project->displayName(), 'action' => __('projects.notify.open'),
            'path' => route('projects.show', $project, false), 'once' => 'approval:'.$this->approval->id.':owner',
        ];
    }

    protected function body(): array
    {
        $project = $this->approval->project;

        return [
            'title' => Project::tidy(__('projects.mail.subject', ['project' => $project->displayName()])),
            'lines' => [Project::tidy(__('projects.mail.approved', ['project' => $project->displayName()]))],
            'facts' => $this->facts(),
            'after' => [__('projects.mail.abilities'), ...__('contract_mail.steps')],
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
