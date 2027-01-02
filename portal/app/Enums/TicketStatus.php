<?php

namespace App\Enums;

/** حالة التذكرة: مفتوحة بانتظار الإدارة، أو أُجيبت بانتظار صاحبها، أو مغلقة. */
enum TicketStatus: string
{
    case Open = 'open';
    case Answered = 'answered';
    case Closed = 'closed';

    /** أيقونة الحالة في الشارات. */
    public function icon(): string
    {
        return match ($this) {
            self::Open => 'clock',
            self::Answered => 'chat',
            self::Closed => 'approve',
        };
    }

    /** لون الشارة من ألوان البوابة. */
    public function tone(): string
    {
        return match ($this) {
            self::Open => 'wait',
            self::Answered => 'now',
            self::Closed => 'ok',
        };
    }
}
