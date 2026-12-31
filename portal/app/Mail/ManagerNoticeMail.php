<?php

namespace App\Mail;

use App\Models\OfferApproval;
use App\Models\Project;
use App\Support\Readable;
use App\Support\Roles\RoleTitles;
use App\Support\Templates\MessageScope;
use Illuminate\Mail\Mailables\Envelope;

/** تنبيه مدير المشروع: اعتماد جديد، أو اعتماد ثانٍ، أو تعذّر بريد المالك. */
class ManagerNoticeMail extends PortalMail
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

        $title = __('projects.notice.'.$key);

        return MessageScope::isWritten('projects.notice.'.$key) ? $title
            : Project::tidy(str_replace(':project', $this->approval->project->mailName(), RoleTitles::fit($title, null, $this->approval->user)));
    }

    public function template(): string
    {
        return 'approval.'.$this->event;
    }

    protected function words(): array
    {
        return ['project' => $this->approval->project->mailName()];
    }

    protected function holders(): array
    {
        return [$this->approval->project->manager, $this->approval->user];
    }

    public function notice(): array
    {
        return [
            'kind' => 'project', 'project' => $this->approval->project_id, 'title' => $this->title(),
            'place' => $this->approval->project->displayName(), 'action' => __('projects.notice.action'),
            'path' => route('projects.people', $this->approval->project_id, false), 'once' => 'approval:'.$this->approval->id.':'.$this->event,
        ];
    }

    protected function body(): array
    {
        $check = $this->event === 'approved' || $this->event === 'mail_failed';

        return [
            'title' => $this->title(),
            'lines' => [$check ? Project::tidy(__('projects.notice.check', ['project' => $this->approval->project->mailName()])) : __('projects.notice.why.'.$this->event)],
            'facts' => [
                [__('projects.notice.approver'), Readable::text($this->approval->approver_name), 'approver'],
                [__('projects.notice.email'), $this->approval->approver_email, 'email'],
                [__('projects.notice.phone'), $this->approval->approver_phone, 'phone'],
                [__('projects.mail.ref'), $this->approval->ref, 'ref'],
            ],
            'actionUrl' => route('projects.people', $this->approval->project_id),
            'actionLabel' => __('projects.notice.action'),
        ];
    }
}
