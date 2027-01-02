<?php

namespace App\Support\Help;

use App\Enums\AuditAction;
use App\Enums\PortalSystem;
use App\Enums\TicketStatus;
use App\Mail\SupportTicketMail;
use App\Models\SupportReply;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit;
use App\Support\Roles\RoleHolders;
use App\Support\SafeMail;
use Illuminate\Support\Collection;

/** تذاكر الدعم الفني: يفتحها صاحب الحساب، ويردّ عليها مسؤول الدعم الفني ومدير النظام، ولا يراها غيرهم. */
class Tickets
{
    public const ROLE = 'support_officer';

    /** من يتولى التذاكر: مسؤول الدعم الفني باسمه، ومدير النظام. */
    public static function handles(User $user): bool
    {
        return Access::isAdmin($user) || Access::holds($user, PortalSystem::It, self::ROLE);
    }

    /** من يصل إلى التذكرة: صاحبها، ومن يتولى التذاكر. */
    public static function canOpen(User $user, SupportTicket $ticket): bool
    {
        return $ticket->user_id === $user->id || self::handles($user);
    }

    /**
     * @param  array{category: string, topic: ?string, subject: ?string, body: string}  $data
     */
    public static function open(User $user, array $data): SupportTicket
    {
        $ticket = SupportTicket::create($data + ['user_id' => $user->id, 'status' => TicketStatus::Open]);
        Audit::record(AuditAction::SupportOpened, $user, meta: ['ticket' => $ticket->id, 'category' => $data['category']]);

        self::send($user, $ticket, 'opened', 'owner', '0');

        foreach (self::staff($user) as $staff) {
            self::send($staff, $ticket, 'opened', 'staff', '0');
        }

        return $ticket;
    }

    /** رد صاحب التذكرة يعيدها إلى الطابور، وردّ مدير النظام يجعلها «أُجيبت». */
    public static function reply(SupportTicket $ticket, User $by, string $body): SupportReply
    {
        $reply = $ticket->replies()->create(['user_id' => $by->id, 'body' => $body]);
        $mine = $ticket->user_id === $by->id;
        $ticket->update(['status' => $mine ? TicketStatus::Open : TicketStatus::Answered, 'last_reply_at' => now()]);
        Audit::record(AuditAction::SupportReplied, $by, meta: ['ticket' => $ticket->id]);
        self::tell($ticket, $by, 'reply', (string) $reply->id);

        return $reply;
    }

    public static function close(SupportTicket $ticket, User $by): void
    {
        $ticket->update(['status' => TicketStatus::Closed, 'closed_at' => now()]);
        Audit::record(AuditAction::SupportClosed, $by, meta: ['ticket' => $ticket->id]);
        self::tell($ticket, $by, 'closed', (string) now()->getTimestamp());
    }

    public static function reopen(SupportTicket $ticket, User $by): void
    {
        $ticket->update(['status' => TicketStatus::Open, 'closed_at' => null]);
        Audit::record(AuditAction::SupportReopened, $by, meta: ['ticket' => $ticket->id]);
        self::tell($ticket, $by, 'reopened', (string) now()->getTimestamp());
    }

    /**
     * عدد تذاكر صاحب الحساب في كل حالة.
     *
     * @return array<string, int>
     */
    public static function counts(User $user): array
    {
        $counts = SupportTicket::where('user_id', $user->id)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return array_map(fn (TicketStatus $status): int => (int) ($counts[$status->value] ?? 0), array_column(TicketStatus::cases(), null, 'value'));
    }

    /** من يُخبَر بما فعله $by: من يتولى التذاكر إن كان صاحبها، وصاحبها إن كان غيره. */
    private static function tell(SupportTicket $ticket, User $by, string $event, string $once): void
    {
        $owner = $ticket->user;

        if ($by->id !== $owner->id) {
            self::send($owner, $ticket, $event, 'owner', $once);

            return;
        }

        foreach (self::staff($by) as $staff) {
            self::send($staff, $ticket, $event, 'staff', $once);
        }
    }

    /** إشعار البوابة وبريد واحد لكل حدث. لا يرمي: تعذّر البريد لا يمنع الحدث. */
    private static function send(User $to, SupportTicket $ticket, string $event, string $audience, string $once): void
    {
        $mail = (new SupportTicketMail($ticket, $event, $audience, $once))->greet($to);

        SafeMail::send($to->inbox(), $mail, $to->locale ?: 'ar', $to->id);
    }

    /**
     * من يتولى التذاكر الآن دون من فعل الحدث: مسؤولو الدعم الفني، فإن لم يوجد أحد فمدير النظام.
     *
     * @return Collection<int, User>
     */
    private static function staff(User $except): Collection
    {
        $officers = RoleHolders::acting(PortalSystem::It, self::ROLE);
        $staff = $officers->isNotEmpty() ? $officers : RoleHolders::acting(PortalSystem::Admin, 'system_admin');

        return $staff->reject(fn (User $user): bool => $user->is($except))->values();
    }
}
