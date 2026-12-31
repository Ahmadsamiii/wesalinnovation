<?php

namespace App\Mail;

use App\Models\Meeting;
use App\Support\Meetings\CalendarFile;
use App\Support\Meetings\MeetingOffer;
use App\Support\Readable;
use App\Support\Roles\RoleTitles;
use App\Support\Templates\MessageScope;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Envelope;

/** حجز موعد الاجتماع أو تغييره أو إلغاؤه: نسخة للجهة، ونسخة لمدير المشروع فيها بيانات التواصل. */
class MeetingMail extends PortalMail
{
    /**
     * @param  'booked'|'moved'|'cancelled'  $event
     */
    public function __construct(public readonly Meeting $meeting, public readonly string $event, public readonly bool $forManager = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title());
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $title = __('meetings.mail.calendar', ['with' => $this->forManager ? $this->meeting->text('organisation') : __('portal.company')]);

        return [Attachment::fromData(fn (): string => CalendarFile::of($this->meeting, $title), 'meeting.ics')->withMime('text/calendar; charset=utf-8; method='.CalendarFile::method($this->meeting))];
    }

    public function template(): string
    {
        return 'meeting.'.($this->forManager ? 'manager_' : 'guest_').$this->event;
    }

    protected function holders(): array
    {
        return [$this->meeting->manager, null];
    }

    public function notice(): ?array
    {
        return $this->forManager ? [
            'kind' => 'meeting', 'project' => null, 'title' => $this->title(),
            'place' => $this->meeting->day().__('meetings.comma').$this->meeting->hours(), 'action' => $this->pageName(),
            'path' => $this->page(false), 'once' => 'meeting:'.$this->meeting->id.':'.$this->event.':'.$this->meeting->starts_at->getTimestamp().':'.$this->meeting->updated_at->getTimestamp(),
        ] : null;
    }

    protected function body(): array
    {
        $side = $this->forManager ? 'manager' : 'organisation';

        return [
            'title' => $this->title(),
            'lines' => [$this->fit('meetings.mail.'.$side.'.'.$this->event)],
            'facts' => $this->facts(),
            'after' => $this->event === 'cancelled' ? [__('meetings.mail.removed')] : [$this->fit('meetings.mail.'.$side.'.place'), __('meetings.mail.attached')],
            'actionUrl' => $this->forManager ? $this->page() : MeetingOffer::url($this->meeting->offer),
            'actionLabel' => $this->forManager ? $this->pageName() : __('meetings.mail.action.'.$this->event),
        ];
    }

    private function fit(string $key): string
    {
        return MessageScope::isWritten($key) ? __($key) : RoleTitles::fit(__($key), $this->meeting->manager);
    }

    private function title(): string
    {
        return __('meetings.mail.title.'.$this->event, ['organisation' => $this->meeting->text('organisation')]);
    }

    /**
     * @return list<array{string, ?string, string}>
     */
    private function facts(): array
    {
        $meeting = $this->meeting;
        $facts = [
            [__('meetings.fact.day'), $meeting->day(), 'day'],
            [__('meetings.fact.time'), $meeting->hours(), 'time'],
            [__('meetings.fact.length'), __('meetings.length'), 'length'],
            [__('meetings.fact.organisation'), $meeting->text('organisation'), 'organisation'],
            [__('meetings.fact.project'), Readable::text($meeting->text('project')), 'project'],
        ];

        if (! $this->forManager) {
            return [...$facts, [$this->fit('meetings.fact.manager'), $meeting->manager->displayName(), 'manager']];
        }

        return [
            ...$facts,
            [__('meetings.fact.name'), Readable::text($meeting->contact_name), 'contact'],
            [__('meetings.fact.email'), $meeting->contact_email, 'email'],
            [__('meetings.fact.phone'), $meeting->contact_phone, 'phone'],
        ];
    }

    private function pageName(): string
    {
        return __($this->event === 'cancelled' ? 'meetings.portal' : 'meetings.open');
    }

    private function page(bool $absolute = true): string
    {
        // بعد الإلغاء قد لا يكون من وصلته الرسالة مدير مشروع، فتفتح له الرئيسية.
        return $this->event === 'cancelled' ? route('home', absolute: $absolute) : route('meetings.index', ['manager' => $this->meeting->manager_id], $absolute);
    }
}
