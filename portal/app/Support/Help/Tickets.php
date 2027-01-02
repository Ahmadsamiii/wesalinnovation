<?php

namespace App\Support\Help;

use App\Enums\AuditAction;
use App\Enums\PortalSystem;
use App\Enums\TicketStatus;
use App\Models\SupportReply;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit;
use App\Support\Roles\RoleHolders;
use Illuminate\Support\Collection;

/** طلبات الدعم: يفتحها صاحب الحساب، ويردّ عليها مدير النظام، ولا يرى تذكرة غيره أحد سوى مدير النظام. */
class Tickets
{
    /** من يصل إلى التذكرة: صاحبها، ومدير النظام. */
    public static function canOpen(User $user, SupportTicket $ticket): bool
    {
        return $ticket->user_id === $user->id || Access::isAdmin($user);
    }

    /**
     * @param  array{category: string, topic: ?string, subject: ?string, body: string}  $data
     */
    public static function open(User $user, array $data): SupportTicket
    {
        $ticket = SupportTicket::create($data + ['user_id' => $user->id, 'status' => TicketStatus::Open]);
        Audit::record(AuditAction::SupportOpened, $user, meta: ['ticket' => $ticket->id, 'category' => $data['category']]);

        foreach (self::admins($user) as $admin) {
            TicketNotices::to($admin, $ticket, 'opened', '0');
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

    /** من يُخبَر بما فعله $by: أصحاب مدير النظام إن كان هو صاحب التذكرة، وصاحبها إن كان غيره. */
    private static function tell(SupportTicket $ticket, User $by, string $event, string $once): void
    {
        $owner = $ticket->user;
        $targets = $by->id === $owner->id ? self::admins($by) : collect([$owner]);

        foreach ($targets as $target) {
            TicketNotices::to($target, $ticket, $event, $once);
        }
    }

    /**
     * أصحاب دور مدير النظام، دون من فعل الحدث.
     *
     * @return Collection<int, User>
     */
    private static function admins(User $except): Collection
    {
        return RoleHolders::acting(PortalSystem::Admin, 'system_admin')->reject(fn (User $admin): bool => $admin->is($except))->values();
    }
}
