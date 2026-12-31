<?php

namespace App\Support\Meetings;

use App\Models\Meeting;

/** ملف تقويم للموعد (RFC 5545)، يُرفق بالبريد فيُضاف إلى أي تقويم. */
class CalendarFile
{
    /** أقصى طول للسطر بالبايت، وما زاد يُكمل في سطر يبدأ بمسافة. */
    private const LINE = 73;

    public static function of(Meeting $meeting, string $title): string
    {
        $stamp = fn ($time): string => $time->copy()->utc()->format('Ymd\THis\Z');
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Wesal Innovation//Portal//EN', 'METHOD:'.self::method($meeting),
            'BEGIN:VEVENT',
            // المعرّف ثابت والتسلسل يزيد، فيحل الموعد الجديد محل القديم في التقويم.
            'UID:meeting-'.$meeting->id.'@wesalinnovation.sa',
            'SEQUENCE:'.max(0, $meeting->updated_at->getTimestamp() - $meeting->created_at->getTimestamp()),
            'DTSTAMP:'.$stamp(now()),
            'DTSTART:'.$stamp($meeting->starts_at),
            'DTEND:'.$stamp($meeting->starts_at->addMinutes(config('portal.meeting.minutes'))),
            'SUMMARY:'.self::escape($title),
            'DESCRIPTION:'.self::escape($meeting->text('project')),
            'ORGANIZER;CN="Wesal Innovation":mailto:'.config('mail.from.address'),
            'STATUS:'.($meeting->cancelled_at === null ? 'CONFIRMED' : 'CANCELLED'),
            'END:VEVENT', 'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /** رابط يفتح تقويم قوقل بالموعد جاهزًا للحفظ، بتوقيت الرياض. لا يحمل غير عنوان الاجتماع واسم المشروع. */
    public static function google(Meeting $meeting, string $title): string
    {
        $stamp = fn ($time): string => $time->copy()->utc()->format('Ymd\THis\Z');

        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE', 'text' => $title, 'details' => $meeting->text('project'), 'ctz' => MeetingTime::ZONE,
            'dates' => $stamp($meeting->starts_at).'/'.$stamp($meeting->starts_at->addMinutes(config('portal.meeting.minutes'))),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** عنوان الموعد في التقويم: اجتماع الانطلاق باسم مشروعه، وغيره مع الشركة. */
    public static function title(Meeting $meeting): string
    {
        return $meeting->isKickoff() ? __('meetings.kickoff.calendar', ['project' => $meeting->text('project')]) : __('meetings.mail.calendar', ['with' => __('portal.company')]);
    }

    /** ملف الإلغاء يحذف الموعد من التقويم. */
    public static function method(Meeting $meeting): string
    {
        return $meeting->cancelled_at === null ? 'PUBLISH' : 'CANCEL';
    }

    private static function escape(string $text): string
    {
        return addcslashes(preg_replace('/\s+/u', ' ', $text), '\\;,');
    }

    /** لا يُقطع الحرف العربي بين سطرين. */
    private static function fold(string $line): string
    {
        $folded = [];

        while (strlen($line) > self::LINE) {
            $part = mb_strcut($line, 0, self::LINE, 'UTF-8');
            $folded[] = $part;
            $line = substr($line, strlen($part));
        }

        return implode("\r\n ", [...$folded, $line]);
    }
}
