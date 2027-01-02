<?php

namespace App\Support\Help;

use App\Models\Notice;
use App\Models\SupportTicket;
use App\Models\User;

/** إشعار البوابة بحدث في تذكرة دعم، باللغتين. لا بريد معه: القالب يُكتب في «قوالب الرسائل» حين يُطلب. */
class TicketNotices
{
    /**
     * @param  string  $event  opened أو reply أو closed أو reopened
     * @param  string  $once  ما يميّز هذا الحدث عن غيره في التذكرة، فلا يتكرر إشعاره
     */
    public static function to(User $to, SupportTicket $ticket, string $event, string $once): void
    {
        Notice::insertOrIgnore([
            'user_id' => $to->id,
            'project_id' => null,
            'kind' => 'support',
            'title' => trans('support.notice.'.$event, ['ref' => $ticket->reference()], 'ar'),
            'title_en' => trans('support.notice.'.$event, ['ref' => $ticket->reference()], 'en'),
            'place' => $ticket->title('ar'),
            'place_en' => $ticket->title('en'),
            'action' => trans('support.notice.action', [], 'ar'),
            'action_en' => trans('support.notice.action', [], 'en'),
            'path' => route('support.show', $ticket->id, false),
            'once' => 'support-'.$ticket->id.'-'.$event.'-'.$once,
            'created_at' => now(),
        ]);
    }
}
