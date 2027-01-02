<?php

namespace App\Mail;

use App\Models\ProfilePhoto;
use Illuminate\Mail\Mailables\Envelope;

/**
 * حدث في صورة شخصية: رُفعت فتنتظر الاعتماد (للمراجع)، أو اعتُمدت أو رُفضت (لصاحبها).
 * لا صورة في الرسالة، والمراجع يفتحها في البوابة. لا تصل منها نسخة إلى متابع الرسائل.
 */
class ProfilePhotoMail extends PortalMail
{
    /**
     * @param  'submitted'|'approved'|'rejected'  $event
     * @param  'owner'|'staff'  $audience  صاحب الصورة أو من يراجعها
     */
    public function __construct(
        public readonly ProfilePhoto $photo,
        public readonly string $event,
        public readonly string $audience,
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
        return __('photos.notice.'.$this->event);
    }

    private function path(): string
    {
        return $this->audience === 'staff' ? route('admin.photos', [], false) : route('account', [], false);
    }

    /** @return array{kind: 'photo', project: null, title: string, place: ?string, action: string, path: string, once: string} */
    public function notice(): array
    {
        return [
            'kind' => 'photo', 'project' => null, 'title' => $this->title(), 'place' => $this->audience === 'staff' ? $this->photo->user->displayName() : null,
            'action' => __('photos.notice.action.'.$this->audience), 'path' => $this->path(),
            'once' => 'photo-'.$this->photo->id.'-'.$this->event,
        ];
    }

    public function template(): string
    {
        return 'photo.'.$this->audience.'_'.$this->event;
    }

    /** @return array<string, string|int|null> */
    protected function words(): array
    {
        return ['person' => $this->photo->user->displayName(), 'reason' => (string) $this->photo->reason];
    }

    protected function body(): array
    {
        return [
            'title' => $this->title(),
            'lines' => [__('photos.mail.'.$this->event.'.'.$this->audience, ['person' => $this->photo->user->displayName()])],
            'facts' => $this->facts(),
            'actionUrl' => url($this->path()),
            'actionLabel' => __('photos.notice.action.'.$this->audience),
        ];
    }

    /** @return list<array{string, string, string}> */
    private function facts(): array
    {
        return match (true) {
            $this->audience === 'staff' => [[__('photos.mail.person'), $this->photo->user->displayName(), 'person']],
            $this->event === 'rejected' => [[__('photos.mail.reason'), (string) $this->photo->reason, 'reason']],
            default => [],
        };
    }
}
