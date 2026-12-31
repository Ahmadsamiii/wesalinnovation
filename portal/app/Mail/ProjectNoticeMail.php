<?php

namespace App\Mail;

use App\Models\Project;
use App\Models\ProjectGate;
use App\Models\ProjectTask;
use App\Support\Projects\ReplyWindow;
use App\Support\Readable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailables\Envelope;

/** تنبيه حدث في المشروع. اسم العنصر بلغة المستلم. */
class ProjectNoticeMail extends PortalMail
{
    /** صفحة المشروع التي يفتحها كل تنبيه. */
    private const PAGES = [
        'deliverable' => 'projects.deliverables', 'gate_opened' => 'projects.approvals', 'gate_reminder' => 'projects.approvals', 'gate_last' => 'projects.approvals',
        'gate_approved' => 'projects.approvals', 'gate_changes' => 'projects.approvals', 'gate_implicit' => 'projects.approvals',
        'phase_started' => 'projects.roadmap', 'invoice' => 'projects.files', 'need_done' => 'projects.needs',
        'comment' => 'projects.deliverables', 'added' => 'projects.show',
    ];

    /** رسائل تطلب قرار المالك، وفيها المهلة وزر يفتح صفحة الاعتماد. */
    private const DECISIONS = ['gate_opened', 'gate_reminder', 'gate_last'];

    public function __construct(public readonly Project $project, public readonly string $key, public readonly ?Model $item = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title());
    }

    public function template(): string
    {
        return 'project.'.$this->key;
    }

    protected function words(): array
    {
        return [
            'item' => $this->item !== null && method_exists($this->item, 'text') ? $this->item->text('name') : '',
            'project' => $this->project->mailName(), 'manager' => Readable::text($this->project->text('manager_name')),
        ];
    }

    protected function holders(): array
    {
        return [$this->project->manager, null];
    }

    protected function body(): array
    {
        return [
            'title' => $this->title(),
            'lines' => [$this->say('notify_body')],
            'actionUrl' => $this->page(),
            'actionLabel' => $this->action(),
            'window' => $this->window(),
        ];
    }

    public function notice(): array
    {
        return [
            'kind' => 'project', 'project' => $this->project->id, 'title' => $this->title(), 'place' => $this->project->displayName(),
            'action' => $this->action(), 'path' => $this->page(false), 'once' => $this->once(),
        ];
    }

    /** تنبيهات النقاط تُعاد حتى تصل، فيُعرف كل حدث بالنقطة ووقته. */
    private function once(): ?string
    {
        $moment = match ($this->key) {
            'gate_opened' => $this->item?->opened_at,
            'gate_reminder', 'gate_last' => $this->item?->due_on,
            'gate_implicit' => $this->item?->decided_at,
            default => null,
        };

        return $moment === null ? null : $this->key.':'.$this->item->getKey().':'.$moment->getTimestamp();
    }

    private function action(): string
    {
        return __(in_array($this->key, self::DECISIONS, true) ? 'projects.window.open_page' : 'projects.notify.open');
    }

    private function window(): ?ReplyWindow
    {
        return in_array($this->key, self::DECISIONS, true) && $this->item instanceof ProjectGate && $this->item->due_on !== null
            ? ReplyWindow::inMail($this->item) : null;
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
        return Project::tidy(__('projects.'.$part.'.'.$this->key, $this->words()));
    }
}
