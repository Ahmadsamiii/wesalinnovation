<?php

namespace App\Support\Engagements;

use App\Models\Engagement;
use App\Models\ProjectEvent;
use App\Models\User;
use App\Support\Roles\RoleTitles;
use Carbon\CarbonImmutable;

/**
 * سجل عقد الخدمات في سجل المشروع، بأنواع تبدأ بـ engagement_. لا يظهر منها شيء للعميل، ولا
 * اسم مقدم الخدمة فيها ولا نص الملاحظات: هما في العقد نفسه.
 */
class EngagementLog
{
    private const PREFIX = 'engagement_';

    /** ما يراه مقدم الخدمة من سجل عقده. ما عداه داخلي. */
    private const SHARED = ['ceo_signed', 'person_returned', 'person_signed', 'launched', 'extended', 'ended', 'cancelled'];

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function write(Engagement $engagement, string $type, User $by, array $meta = []): void
    {
        $engagement->project->events()->create(['user_id' => $by->id, 'type' => self::PREFIX.$type, 'meta' => [
            'engagement' => $engagement->id, 'role' => EngagementAccess::role($by, $engagement, self::action($type)), ...$meta,
        ]]);
    }

    /** الفعل الذي سجّل هذا الحدث، ومنه صفة صاحبه. ما عدا المراجعة والتوقيع لمدير المشروع. */
    private static function action(string $type): string
    {
        return match (true) {
            $type === 'legal_approved' => 'approve',
            str_ends_with($type, '_returned') => 'return',
            str_ends_with($type, '_signed') => 'sign',
            default => 'edit',
        };
    }

    /**
     * @return list<array{type: string, title: string, person: ?string, role: ?string, date: string}>
     */
    public static function of(Engagement $engagement, bool $internal = true): array
    {
        $shown = array_map(fn (string $type): string => self::PREFIX.$type, self::SHARED);

        return $engagement->project->events()->where('type', 'like', self::PREFIX.'%')->where('meta->engagement', $engagement->id)
            // ما سبق ربط حسابه أو جرى داخل الشركة لا يعنيه.
            ->when(! $internal, fn ($query) => $query->whereIn('type', $shown))
            ->with('user')->orderBy('id')->get()->map(fn (ProjectEvent $event): array => self::entry($event))->values()->all();
    }

    private static function day(?string $day): string
    {
        return $day === null ? '' : (string) EngagementFacts::day(CarbonImmutable::parse($day));
    }

    /**
     * @return array{type: string, title: string, person: ?string, role: ?string, date: string}
     */
    private static function entry(ProjectEvent $event): array
    {
        $role = $event->meta['role'] ?? null;
        $type = substr($event->type, strlen(self::PREFIX));

        return [
            'type' => $type,
            'title' => RoleTitles::acted(__('engagements.server.log.'.$type, ['version' => $event->meta['version'] ?? '', 'to' => self::day($event->meta['to'] ?? null)]), $role, $event->user),
            'person' => $event->user?->displayName(),
            'role' => $role === null ? null : RoleTitles::acted(__('engagements.server.roles.'.$role), $role, $event->user),
            'date' => EngagementFacts::time($event->created_at),
        ];
    }
}
