<?php

namespace App\Support\Staff;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Roles\RoleName;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Collection;

/** ما تغيّر في الحسابات والأدوار، ومن غيّره ومتى. */
class ChangeLog
{
    private const SHOWN = [
        AuditAction::RoleGranted, AuditAction::RoleRevoked, AuditAction::RoleBackupSet,
        AuditAction::Invited, AuditAction::Activated, AuditAction::TwoFactorReset,
        AuditAction::AccountSuspended, AuditAction::AccountRestored,
        AuditAction::MemberMoved, AuditAction::DepartmentSaved,
        AuditAction::ClientCreated, AuditAction::OwnerStopped, AuditAction::MemberRestored,
        AuditAction::DutyFactsSaved, AuditAction::DutyRuleSaved, AuditAction::DutyRuleReviewed,
    ];

    /**
     * @return Paginator<int, array{date: mixed, title: string, detail: ?string, person: ?string, by: ?string}>
     */
    public static function page(): Paginator
    {
        $page = AuditLog::whereIn('action', self::SHOWN)->orderByDesc('id')->simplePaginate(40);
        $entries = collect($page->items());
        $people = User::whereIn('id', $entries->pluck('user_id')->merge($entries->flatMap(fn (AuditLog $entry) => [$entry->meta['by'] ?? null, $entry->meta['projects_to'] ?? null]))
            ->filter(fn ($id): bool => is_int($id))->unique())->get()->keyBy('id');

        return $page->through(fn (AuditLog $entry): array => self::row($entry, $people));
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  Collection<int, User>  $people
     */
    private static function detail(array $meta, Collection $people): ?string
    {
        $receiver = $people->get($meta['projects_to'] ?? 0)?->displayName();

        return match (true) {
            isset($meta['role'], $meta['system']) => RoleName::full($meta['role'], $meta['system'])
                .($receiver === null ? '' : '. '.__('admin.roles.moved', ['name' => $receiver])),
            isset($meta['personal_changed']) => __('admin.log.personal_changed'),
            // دعوة أرسلتها البوابة بلا أمر من أحد.
            isset($meta['with']) => __('admin.log.with.'.$meta['with']),
            default => $meta['code'] ?? null,
        };
    }

    /**
     * @param  Collection<int, User>  $people
     * @return array{date: mixed, title: string, detail: ?string, person: ?string, by: ?string}
     */
    private static function row(AuditLog $entry, Collection $people): array
    {
        $meta = $entry->meta ?? [];
        $by = $meta['by'] ?? null;
        $cleared = $entry->action === AuditAction::RoleBackupSet && ($meta['after'] ?? null) === null;

        return [
            'date' => $entry->created_at->timezone('Asia/Riyadh'),
            'title' => __('admin.log.action.'.$entry->action->value.($cleared ? '_cleared' : '')),
            'detail' => self::detail($meta, $people),
            'person' => $people->get($entry->user_id)?->displayName(),
            // رقم: موظف من الشاشة. ونص: حساب من نفّذ الأمر على الخادم.
            'by' => is_int($by) ? $people->get($by)?->displayName() : ($by === null ? null : __('admin.log.server', ['name' => $by])),
        ];
    }
}
