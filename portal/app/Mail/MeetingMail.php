<?php

namespace App\Mail;

use App\Models\Meeting;
use App\Models\Project;
use App\Support\Meetings\CalendarFile;
use App\Support\Meetings\MeetingOffer;
use App\Support\Readable;
use App\Support\Roles\RoleTitles;
use App\Support\Templates\MessageScope;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Lang;

/** حجز موعد الاجتماع أو تغييره أو إلغاؤه: نسخة للجهة، ونسخة لمدير المشروع فيها بيانات التواصل. */
class MeetingMail extends PortalMail
{
    /** تذكيران للجهة قبل الاجتماع. */
    public const REMINDERS = ['morning', 'hour'];

    public readonly bool $invited;

    /**
     * @param  'booked'|'moved'|'cancelled'|'morning'|'hour'  $event  الأخيران تذكيران للجهة قبل الاجتماع
     * @param  ?string  $invitedBy  اسم من دعا هذا الشخص إلى الاجتماع، فإن وُجد فهو مدعو يصله الموعد وملف التقويم، لا رابط تغييره
     */
    public function __construct(public readonly Meeting $meeting, public readonly string $event, public readonly bool $forManager = false, public readonly ?string $invitedBy = null)
    {
        $this->invited = $invitedBy !== null;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title());
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        if ($this->isReminder()) {
            return [];
        }

        $title = $this->meeting->isKickoff() ? CalendarFile::title($this->meeting)
            : __('meetings.mail.calendar', ['with' => $this->forManager ? $this->meeting->text('organisation') : __('portal.company')]);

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
            'place' => $this->meeting->day().__('meetings.comma').$this->meeting->hours(), 'action' => $this->lean() ? __('meetings.contract') : $this->pageName(),
            'path' => $this->lean() ? $this->contractPage() : $this->page(false), 'once' => 'meeting:'.$this->meeting->id.':'.$this->event.':'.$this->meeting->starts_at->getTimestamp().':'.$this->meeting->updated_at->getTimestamp(),
        ] : null;
    }

    protected function body(): array
    {
        $side = $this->forManager ? 'manager' : 'organisation';
        [$url, $label] = $this->action();

        return [
            'title' => $this->title(),
            'lines' => [$this->fit($this->invited && $this->event === 'cancelled' ? 'meetings.mail.invited_cancelled' : $this->lineKey($side, $this->event))],
            'facts' => $this->facts(),
            'after' => $this->after($side),
            'actionUrl' => $url,
            'actionLabel' => $label,
        ] + $this->platform();
    }

    /**
     * تذكير الجهة يحمل رابط الدخول إلى المنصة أيضًا، ولا حساب للمدعو.
     *
     * @return array<string, string>
     */
    private function platform(): array
    {
        if (! $this->isReminder() || $this->forManager || $this->invited) {
            return [];
        }

        return ['secondUrl' => route('login'), 'secondLabel' => __('meetings.mail.platform')];
    }

    private function isReminder(): bool
    {
        return in_array($this->event, self::REMINDERS, true);
    }

    /**
     * @return list<string>
     */
    private function after(string $side): array
    {
        if ($this->event === 'cancelled') {
            return [__('meetings.mail.removed')];
        }

        $invited = $this->invited ? [__('meetings.mail.invited', ['name' => $this->invitedBy, 'project' => $this->meeting->text('project')])] : [];

        $platform = $this->isReminder() && ! $this->forManager && ! $this->invited ? [__('meetings.mail.platform_note')] : [];

        $place = $this->fit($this->lineKey($side, 'place'));

        return array_values(array_filter([...$invited, $place, ...$platform, ...($this->isReminder() ? [] : [__('meetings.mail.attached')])], fn (string $line): bool => $line !== ''));
    }

    /**
     * زر الرسالة: لمن حجز رابط موعده، وللمدعو حفظه في تقويمه، وللمدير صفحة مواعيده.
     *
     * @return array{?string, ?string}
     */
    private function action(): array
    {
        // تأكيد موعد اجتماع الانطلاق: الزر يحفظه في التقويم لمن حجزه ولمدير المشروع وللمدير التنفيذي.
        if ($this->meeting->isKickoff() && ! $this->invited && in_array($this->event, ['booked', 'moved'], true)) {
            return [CalendarFile::google($this->meeting, CalendarFile::title($this->meeting)), __('meetings.mail.kickoff_action')];
        }

        if ($this->forManager) {
            return [$this->page(), $this->pageName()];
        }

        if ($this->invited) {
            return $this->event === 'cancelled' ? [null, null] : [CalendarFile::google($this->meeting, CalendarFile::title($this->meeting)), __('meetings.google')];
        }

        return [MeetingOffer::url($this->meeting->offer, $this->meeting->kind), __('meetings.mail.action.'.$this->event)];
    }

    private function fit(string $key): string
    {
        $words = ['project' => Readable::text($this->meeting->text('project'))];

        return MessageScope::isWritten($key) ? __($key, $words) : RoleTitles::fit(__($key, $words), $this->meeting->manager);
    }

    /** نص اجتماع الانطلاق يذكر مشروعه، ما لم يُكتب نص آخر للقالب من الشاشة. */
    private function lineKey(string $side, string $part): string
    {
        $key = 'meetings.mail.'.$side.'.'.$part;
        $kickoff = 'meetings.mail.kickoff_lines.'.$side.'.'.$part;

        return $this->meeting->isKickoff() && ! MessageScope::isWritten($key) && Lang::has($kickoff) ? $kickoff : $key;
    }

    /** نسخة من الاجتماع لمن ليس مدير المشروع (المدير التنفيذي): بلا بريد من حجز ولا جواله. */
    private function lean(): bool
    {
        return $this->forManager && $this->meeting->isKickoff() && $this->recipient !== null && ! $this->recipient->is($this->meeting->manager);
    }

    private function contractPage(): string
    {
        $project = Project::where('offer_code', $this->meeting->offer)->value('id');

        return $project === null ? route('home', absolute: false) : route('contract.show', $project, false);
    }

    private function title(): string
    {
        // اجتماع الانطلاق يُعرف باسم مشروعه، ومن دُعي إليه يصله عنوان الدعوة.
        if ($this->meeting->isKickoff()) {
            return __('meetings.mail.kickoff.'.($this->invited && $this->event === 'booked' ? 'invite' : $this->event), ['project' => Readable::text($this->meeting->text('project'))]);
        }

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
            ...($this->lean() ? [] : [
                [__('meetings.fact.email'), $meeting->contact_email, 'email'],
                [__('meetings.fact.phone'), $meeting->contact_phone, 'phone'],
            ]),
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
