<?php

namespace Tests\Feature\Templates;

use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Mail\PortalMail;
use App\Mail\SupportTicketMail;
use App\Models\SupportTicket;

/** رسائل تذاكر الدعم الفني، من تذكرة مخترعة لا تُحفظ. في صنف يملك $owner و$pm. */
trait SupportMailSet
{
    /**
     * @return array<string, PortalMail>
     */
    protected function supportMails(): array
    {
        $ticket = (new SupportTicket)->forceFill([
            'id' => 901, 'category' => TicketCategory::Data, 'subject' => 'تحديث رقم الجوال', 'status' => TicketStatus::Open,
        ])->setRelation('user', $this->pm);
        $mails = [];

        foreach (['opened', 'reply', 'closed', 'reopened'] as $event) {
            $mails['support.owner_'.$event] = (new SupportTicketMail($ticket, $event, 'owner'))->greet($this->pm);
            $mails['support.staff_'.$event] = (new SupportTicketMail($ticket, $event, 'staff'))->greet($this->ceo);
        }

        return $mails;
    }
}
