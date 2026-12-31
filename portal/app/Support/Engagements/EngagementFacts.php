<?php

namespace App\Support\Engagements;

use App\Enums\UserStatus;
use App\Models\Engagement;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\ContractFacts;
use App\Support\Contracts\Roster;
use App\Support\Contracts\Values;
use App\Support\Projects\WorkingDays;
use App\Support\Readable;
use App\Support\Roles\RoleTitles;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** عقد الخدمات كما يُقرأ في الشاشات والرسائل بلغة القارئ: حالته، وخطواته، وملخصه، وتواريخه. */
class EngagementFacts
{
    /**
     * حالة العقد في كلمة. المفتاح: draft أو returned أو legal أو ceo أو blocked أو person أو
     * upcoming أو active أو finished أو ended أو cancelled.
     *
     * @return array{key: string, label: string}
     */
    public static function status(Engagement $engagement, Roster $roster = new Roster): array
    {
        $key = match (true) {
            $engagement->isReturned() => 'returned',
            EngagementSigning::blocked($engagement, $roster) => 'blocked',
            ! $engagement->isDone() => $engagement->step,
            $engagement->ended_at !== null => 'ended',
            $engagement->isOver() => 'finished',
            $engagement->starts_on->toDateString() > WorkingDays::today()->toDateString() => 'upcoming',
            default => 'active',
        };

        return ['key' => $key, 'label' => self::fit(__('engagements.server.status.'.$key), $engagement)];
    }

    /** ما ينتظره العقد الآن: «توقيع المدير التنفيذي» مثلًا. */
    public static function waiting(Engagement $engagement): string
    {
        return self::fit(__('engagements.server.waiting.'.$engagement->step), $engagement);
    }

    /** عقد مَن هو وفي أي مشروع. لمن يعمل للشركة: في المشروع الواحد أكثر من عقد. ومقدم الخدمة يعرف اسمه. */
    public static function place(Engagement $engagement, ?User $reader): string
    {
        $project = $engagement->project->displayName();

        return $reader?->isStaff() ? $engagement->displayName().__('contracts.server.place.separator').$project : $project;
    }

    /** أسماء من ينتظرهم العقد الآن، أو فراغ. */
    public static function people(Engagement $engagement, Roster $roster = new Roster): string
    {
        return EngagementAccess::waiting($engagement, $roster)->map(fn (User $user): string => $user->displayName())->implode(__('contracts.server.place.separator'));
    }

    /**
     * خطوات العقد وحالة كل منها. خطوة الشؤون القانونية التي تُجووزت لا تظهر.
     *
     * @return list<array{key: string, label: string, state: 'done'|'now'|'next'}>
     */
    public static function track(Engagement $engagement): array
    {
        $steps = array_values(array_filter(EngagementFlow::STEPS, fn (string $step): bool => $step !== 'legal' || self::hasLegalStep($engagement)));
        $now = array_search($engagement->step, $steps, true);

        return array_map(fn (string $step, int $index): array => [
            'key' => $step, 'label' => self::fit(__('engagements.server.track.'.$step), $engagement),
            'state' => $engagement->isDone() || ($now !== false && $index < $now) ? 'done' : ($index === $now ? 'now' : 'next'),
        ], $steps, array_keys($steps));
    }

    /**
     * ملخص العقد. القيمة فيه، فلا يُعرض إلا لمن له صفة في العقد.
     *
     * @return list<array{string, string}>
     */
    public static function summary(Engagement $engagement): array
    {
        $rows = [
            ['number', $engagement->number],
            ['project', $engagement->project->displayName()],
            ['service', Readable::text($engagement->service)],
            ['amount', $engagement->amount_halalas === 0 ? null : Values::money($engagement->amount_halalas, app()->getLocale())],
            ['effective', $engagement->effective_at === null ? null : self::date($engagement->effective_at)],
            ...self::period($engagement),
        ];

        return self::labelled($rows);
    }

    /**
     * بيانات رسالة العقد. لا تُذكر فيها القيمة أبدًا.
     *
     * @return list<array{string, string, string}> اسم البيان وقيمته ومفتاحه في قالب الرسالة
     */
    public static function mail(Engagement $engagement, string $key, ?User $recipient): array
    {
        $brief = [['provider', $engagement->displayName()], ['service', Readable::text($engagement->service)], ...self::period($engagement)];
        $facts = match ($key) {
            'legal', 'r_legal', 'ceo', 'r_ceo' => $brief,
            'returned' => [['provider', $engagement->displayName()], ['note', $engagement->notes()->where('kind', 'return')->latest('id')->first()?->body]],
            'r_draft' => [['provider', $engagement->displayName()], ['returned_on', self::date($engagement->step_since)]],
            'sign', 'r_sign' => [['service', Readable::text($engagement->service)], ...self::period($engagement), ['username', $recipient?->status === UserStatus::Invited ? $recipient->email : null]],
            'signed' => [['number', $engagement->number], ['provider', $engagement->displayName()], ['starts_on', self::day($engagement->starts_on)], ['ends_on', self::day($engagement->ends_on)]],
            'copy' => [['number', $engagement->number], ['effective', $engagement->effective_at === null ? null : self::date($engagement->effective_at)], ['starts_on', self::day($engagement->starts_on)], ['ends_on', self::day($engagement->ends_on)]],
            'cancelled' => [['manager', Readable::text($engagement->project->text('manager_name'))], ['manager_phone', $engagement->project->manager_phone]],
            'ended' => [['number', $engagement->number], ['manager', Readable::text($engagement->project->text('manager_name'))], ['manager_phone', $engagement->project->manager_phone]],
            'ending' => [['number', $engagement->number], ['provider', $engagement->displayName()]],
            'ending_person' => [['number', $engagement->number]],
            'extended' => [['number', $engagement->number], ['ends_on', self::day($engagement->ends_on)]],
            'late' => [['provider', $engagement->displayName()], ['step', self::waiting($engagement)], ['waiting_on', self::people($engagement)]],
            default => [],
        };

        return array_map(fn (array $fact): array => [self::fit($fact[0], $engagement), $fact[1], $fact[2]], self::labelled($facts, true));
    }

    /** آخر يوم يقرأ فيه مقدم الخدمة عقده بعد نهايته، أو لا شيء ما دام العقد قائمًا. */
    public static function readableUntil(Engagement $engagement): ?CarbonImmutable
    {
        $end = match (true) {
            $engagement->ended_at !== null => CarbonImmutable::parse($engagement->ended_at)->timezone('Asia/Riyadh'),
            $engagement->isDone() && $engagement->isOver() => $engagement->ends_on,
            default => null,
        };

        return $end?->addDays((int) config('engagements.read_days'));
    }

    public static function date(CarbonInterface $date): string
    {
        return ContractFacts::date($date);
    }

    public static function time(CarbonInterface $date): string
    {
        return ContractFacts::time($date);
    }

    /** يوم بلا وقت، فلا تنقله المنطقة الزمنية إلى يوم آخر. */
    public static function day(?CarbonInterface $day): ?string
    {
        return $day === null ? null : self::date(CarbonImmutable::parse($day->toDateString(), 'Asia/Riyadh'));
    }

    public static function months(int $months): string
    {
        return trans_choice('engagements.server.text.months', $months, ['months' => $months]);
    }

    /**
     * @return list<array{string, ?string}>
     */
    private static function period(Engagement $engagement): array
    {
        return [
            ['starts_on', self::day($engagement->starts_on)],
            ['days', $engagement->days === null ? null : trans_choice('contracts.server.text.working_days', $engagement->days, ['days' => $engagement->days])],
            ['support_months', $engagement->support_months === null ? null : self::months($engagement->support_months)],
            ['launched_on', self::day($engagement->launched_on)],
            // نهاية العقد الذي يشمل الدعم تتحدد بالإطلاق الفعلي، وقبله تقدير.
            [$engagement->hasSupport() && $engagement->launched_on === null ? 'expected_end' : 'ends_on', self::day($engagement->ends_on)],
        ];
    }

    /**
     * @param  list<array{string, ?string}>  $rows
     * @param  bool  $keyed  مع كل بيان مفتاحه في قالب الرسالة
     * @return list<array{string, string}|array{string, string, string}>
     */
    private static function labelled(array $rows, bool $keyed = false): array
    {
        return array_values(array_map(
            fn (array $row): array => [__('engagements.server.facts.'.$row[0]), $row[1], ...($keyed ? [$row[0]] : [])],
            array_filter($rows, fn (array $row): bool => filled($row[1])),
        ));
    }

    /** مرّت النسخة القائمة بالشؤون القانونية، أو هي عندها. */
    private static function hasLegalStep(Engagement $engagement): bool
    {
        $last = $engagement->project->events()->where('meta->engagement', $engagement->id)->whereIn('type', ['engagement_sent', 'engagement_legal_skipped'])->latest('id')->first();

        return $last === null || $engagement->step === 'draft' ? ! ContractAccess::legalVacant() : $last->type !== 'engagement_legal_skipped';
    }

    private static function fit(string $text, Engagement $engagement): string
    {
        return RoleTitles::fit($text, $engagement->project->manager);
    }
}
