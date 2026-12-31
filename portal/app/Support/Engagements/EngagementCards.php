<?php

namespace App\Support\Engagements;

use App\Models\Engagement;
use App\Models\User;
use App\Support\Contracts\Roster;
use App\Support\Readable;

/** عقد الخدمات في سطر من قائمة: مع من، ولأي خدمة، ومتى، وعند من هو الآن. ولا تُذكر فيه القيمة. */
class EngagementCards
{
    /** لون الحالة وأيقونتها كما في مكوّن state. ما ليس هنا عقد لم يُرسل أو انتهى. */
    private const LOOKS = [
        'returned' => 'changes', 'blocked' => 'changes', 'legal' => 'review', 'ceo' => 'review', 'person' => 'review',
        'upcoming' => 'ready', 'active' => 'done',
    ];

    /**
     * @return array{url: string, name: string, icon: string, service: string, project: string, number: ?string, status: string, look: string, period: string, waiting: ?string, mine: bool}
     */
    public static function of(Engagement $engagement, User $user, Roster $roster = new Roster): array
    {
        $status = EngagementFacts::status($engagement, $roster);

        return [
            'url' => route('engagements.show', $engagement->id),
            'name' => $engagement->displayName(),
            'icon' => $engagement->isPerson() ? 'user' : 'people',
            'service' => Readable::text($engagement->service) ?? '',
            'project' => $engagement->project->displayName(),
            'number' => $engagement->number,
            'status' => $status['label'],
            'look' => self::LOOKS[$status['key']] ?? 'off',
            'period' => self::period($engagement),
            'waiting' => in_array($engagement->step, EngagementAccess::OPEN, true) ? self::waiting($engagement, $roster) : null,
            'mine' => EngagementTasks::awaits($engagement, $user, $roster),
        ];
    }

    /** نهاية العقد الذي يشمل الدعم تقدير حتى يُسجَّل الإطلاق الفعلي. */
    private static function period(Engagement $engagement): string
    {
        [$start, $end] = [EngagementFacts::day($engagement->starts_on), EngagementFacts::day($engagement->ends_on)];
        $key = match (true) {
            $start === null => 'undated',
            $end === null => 'starts',
            $engagement->hasSupport() && $engagement->launched_on === null => 'expected',
            default => 'period',
        };

        // التاريخ لا ينقسم بين سطرين في الجوال.
        return __('engagements.ui.card.'.$key, str_replace(' ', "\u{A0}", ['start' => (string) $start, 'end' => (string) $end]));
    }

    private static function waiting(Engagement $engagement, Roster $roster): string
    {
        $people = EngagementFacts::people($engagement, $roster);

        return __($people === '' ? 'contracts.ui.index.since' : 'engagements.ui.card.with', ['people' => $people, 'date' => EngagementFacts::date($engagement->step_since)]);
    }
}
