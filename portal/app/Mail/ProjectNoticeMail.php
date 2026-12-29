<?php

namespace App\Mail;

use App\Models\Project;
use App\Models\ProjectTask;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailables\Envelope;

/** تنبيه حدث في المشروع. اسم العنصر بلغة المستلم. */
class ProjectNoticeMail extends PortalMail
{
    /** صفحة المشروع التي يفتحها كل تنبيه. */
    private const PAGES = [
        'deliverable' => 'projects.deliverables', 'gate_opened' => 'projects.approvals', 'gate_reminder' => 'projects.approvals',
        'gate_approved' => 'projects.approvals', 'gate_changes' => 'projects.approvals', 'gate_implicit' => 'projects.approvals',
        'phase_started' => 'projects.roadmap', 'invoice' => 'projects.files', 'need_done' => 'projects.needs',
        'comment' => 'projects.deliverables', 'added' => 'projects.show',
    ];

    public function __construct(public readonly Project $project, public readonly string $key, public readonly ?Model $item = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title());
    }

    protected function body(): array
    {
        return [
            'title' => $this->title(),
            'lines' => [$this->title(), __('projects.notify.source', ['project' => $this->project->displayName()])],
            'actionUrl' => route($this->item instanceof ProjectTask ? 'projects.roadmap' : self::PAGES[$this->key], $this->project),
            'actionLabel' => __('projects.notify.open'),
        ];
    }

    private function title(): string
    {
        $item = $this->item !== null && method_exists($this->item, 'text') ? $this->item->text('name') : '';

        return __('projects.notify.'.$this->key, ['item' => $item, 'project' => $this->project->displayName()]);
    }
}
