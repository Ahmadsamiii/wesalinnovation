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
            'lines' => [$this->say('notify_body')],
            'actionUrl' => $this->page(),
            'actionLabel' => __('projects.notify.open'),
        ];
    }

    public function notice(): array
    {
        return [
            'kind' => 'project', 'project' => $this->project->id, 'title' => $this->title(), 'place' => $this->project->displayName(),
            'action' => __('projects.notify.open'), 'path' => $this->page(false), 'once' => $this->once(),
        ];
    }

    /** تنبيهات النقاط تُعاد حتى تصل، فيُعرف كل حدث بالنقطة ووقته. */
    private function once(): ?string
    {
        $moment = match ($this->key) {
            'gate_opened' => $this->item?->opened_at,
            'gate_reminder' => $this->item?->due_on,
            'gate_implicit' => $this->item?->decided_at,
            default => null,
        };

        return $moment === null ? null : $this->key.':'.$this->item->getKey().':'.$moment->getTimestamp();
    }

    private function page(bool $absolute = true): string
    {
        return route($this->item instanceof ProjectTask ? 'projects.roadmap' : self::PAGES[$this->key], $this->project, $absolute);
    }

    private function title(): string
    {
        return $this->say('notify');
    }

    private function say(string $part): string
    {
        $item = $this->item !== null && method_exists($this->item, 'text') ? $this->item->text('name') : '';

        return __('projects.'.$part.'.'.$this->key, ['item' => $item, 'project' => $this->project->displayName()]);
    }
}
