<?php

namespace App\Mail;

use App\Models\SupportTicket;
use Illuminate\Mail\Mailables\Envelope;

/**
 * حدث في تذكرة دعم فني: رفعها، أو رد عليها، أو إغلاقها، أو إعادة فتحها.
 * لا يحمل نص الرد. رقم التذكرة ورابط فتحها، وصاحبها يقرأ الرد في البوابة.
 * لا تصل منه نسخة إلى متابع الرسائل، فالتذكرة تخص صاحبها.
 */
class SupportTicketMail extends PortalMail
{
    /**
     * @param  'opened'|'reply'|'closed'|'reopened'  $event
     * @param  'owner'|'staff'  $audience  صاحب التذكرة أو من يتولاها
     */
    public function __construct(
        public readonly SupportTicket $ticket,
        public readonly string $event,
        public readonly string $audience,
        public readonly string $once = '0',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title());
    }

    public function copied(): bool
    {
        return false;
    }

    private function title(): string
    {
        return __('support.notice.'.$this->event, ['ticket' => $this->ticket->reference()]);
    }

    /** @return array{kind: 'support', project: null, title: string, place: string, action: string, path: string, once: string} */
    public function notice(): array
    {
        return [
            'kind' => 'support', 'project' => null, 'title' => $this->title(), 'place' => $this->ticket->title(),
            'action' => __('support.notice.action'), 'path' => route('support.show', $this->ticket->id, false),
            'once' => 'support-'.$this->ticket->id.'-'.$this->event.'-'.$this->once,
        ];
    }

    public function template(): string
    {
        return 'support.'.$this->audience.'_'.$this->event;
    }

    /** @return array<string, string|int|null> */
    protected function words(): array
    {
        return ['ticket' => $this->ticket->reference(), 'person' => $this->ticket->user->displayName()];
    }

    protected function body(): array
    {
        return [
            'title' => $this->title(),
            'lines' => [__('support.mail.'.$this->event.'.'.$this->audience, ['person' => $this->ticket->user->displayName()])],
            'facts' => [
                [__('support.reference'), $this->ticket->reference(), 'number'],
                [__('support.mail.subject'), $this->ticket->title(), 'title'],
                [__('support.mail.status'), __('support.status.'.$this->ticket->status->value), 'state'],
            ],
            'actionUrl' => route('support.show', $this->ticket),
            'actionLabel' => __('support.notice.action'),
        ];
    }
}
