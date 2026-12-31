<?php

namespace App\Mail;

use App\Models\OfferApproval;
use App\Models\Project;
use App\Support\Intake\ApprovalDocument;
use App\Support\Readable;
use App\Support\Roles\RoleTitles;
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
            subject: $this->title(),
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

    public function template(): string
    {
        return $this->activationUrl === null ? 'owner.approved' : 'owner.activation';
    }

    /** الإشعار بلا رابط تفعيل، فقالبه واحد. */
    public function noticeTemplate(): string
    {
        return 'owner.approved';
    }

    protected function words(): array
    {
        return ['project' => $this->approval->project->mailName(), 'hours' => config('portal.invite_hours')];
    }

    protected function holders(): array
    {
        return [$this->approval->project->manager, $this->approval->user];
    }

    public function copied(): bool
    {
        return $this->activationUrl === null;
    }

    public function notice(): array
    {
        $project = $this->approval->project;

        return [
            'kind' => 'project', 'project' => $project->id, 'title' => $this->title(),
            'place' => $project->displayName(), 'action' => __('projects.notify.open'),
            'path' => route('projects.show', $project, false), 'once' => 'approval:'.$this->approval->id.':owner',
        ];
    }

    private function title(): string
    {
        return Project::tidy(__('projects.mail.subject', ['project' => $this->approval->project->mailName()]));
    }

    protected function body(): array
    {
        $project = $this->approval->project;

        return [
            'title' => $this->title(),
            'lines' => [Project::tidy(__('projects.mail.approved', ['project' => $project->mailName()]))],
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
     * @return list<array{string, ?string, string}>
     */
    private function facts(): array
    {
        $project = $this->approval->project;
        $date = $this->approval->approved_at->timezone('Asia/Riyadh')->locale(app()->getLocale())->isoFormat('D MMMM YYYY');

        return [
            [__('projects.mail.ref'), $this->approval->ref, 'ref'],
            [__('projects.mail.date'), $date, 'approved_on'],
            [__('projects.mail.total'), __('projects.mail.amount', ['amount' => number_format($project->total_halalas / 100)]), 'total'],
            [__('projects.mail.duration'), __('projects.mail.days', ['days' => trans_choice('contracts.server.text.working_days', $project->duration_days, ['days' => $project->duration_days])]), 'duration'],
            [RoleTitles::fit(__('projects.mail.manager'), $project->manager), Readable::text($project->text('manager_name')), 'manager'],
            [RoleTitles::fit(__('projects.mail.manager_phone'), $project->manager), $project->manager_phone, 'manager_phone'],
            [__('projects.mail.system'), route('home'), 'system'],
            [__('projects.mail.username'), $this->approval->user->email, 'username'],
            [__('projects.mail.role'), RoleTitles::fit(__('projects.mail.owner'), null, $this->approval->user), 'role'],
        ];
    }
}
