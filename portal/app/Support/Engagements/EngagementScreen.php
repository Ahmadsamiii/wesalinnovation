<?php

namespace App\Support\Engagements;

use App\Enums\UserStatus;
use App\Models\Engagement;
use App\Models\EngagementNote;
use App\Models\Project;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\Document;
use App\Support\Contracts\Values;
use App\Support\ProjectAccess;
use App\Support\Projects\WorkingDays;
use App\Support\Readable;
use App\Support\Roles\RoleTitles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** صفحة عقد الخدمات كما يراها من يفتحها: حالته، وملخصه، ونصه، وما يفعله هذا الشخص فيه الآن. */
class EngagementScreen
{
    private const ACTIONS = ['edit', 'send', 'approve', 'return', 'sign', 'cancel', 'end', 'launch', 'extend'];

    /** بيانات الملخص التي تخص المدة، وما عداها عن العقد نفسه. */
    private const PERIOD = ['starts_on', 'days', 'support_months', 'launched_on', 'expected_end', 'ends_on'];

    /** خطوات داخلية لا يُقال لمقدم الخدمة منها إلا أن العقد قيد التعديل. */
    private const PREPARING = ['draft', 'returned', 'legal', 'ceo', 'blocked'];

    /** خانات جدول المكونات السابقة قبل أن يعبئها مقدم الخدمة: نقاط قصيرة، لا عبارة نقص. */
    private const LATER = '......';

    /**
     * ما تشترك فيه صفحات العقد: القراءة والتوقيع والرمز.
     *
     * @return array<string, mixed>
     */
    public static function frame(Engagement $engagement, User $user): array
    {
        $internal = EngagementAccess::isInternal(EngagementAccess::capacities($user, $engagement));

        return [
            'engagement' => $engagement, 'project' => $engagement->project, 'user' => $user, 'internal' => $internal,
            'role' => $internal ? ProjectAccess::role($user, $engagement->project) : null,
            'title' => $internal ? __('engagements.show.title', ['name' => $engagement->displayName()]) : __('engagements.show.title_own'),
            'tag' => self::tag($engagement, $internal),
            'track' => $internal ? EngagementFacts::track($engagement) : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function show(Engagement $engagement, User $user): array
    {
        $internal = EngagementAccess::isInternal(EngagementAccess::capacities($user, $engagement));
        $can = array_combine(self::ACTIONS, array_map(fn (string $action): bool => EngagementAccess::canAct($user, $engagement, $action), self::ACTIONS));
        $decides = $can['sign'] || $can['approve'];

        return [
            // من ينتظره العقد يرى ما يلزمه في لوحة القرار، ولا يحتاج إلى وصف الحالة.
            'can' => $can, 'decides' => $decides, 'state' => $decides ? null : self::state($engagement, $internal),
            'document' => self::document($engagement, $user), 'groups' => self::groups($engagement, $internal), 'notes' => self::notes($engagement, $user, $internal),
            'log' => $internal ? EngagementLog::of($engagement) : [], 'next' => ContractAccess::legalVacant() ? 'ceo' : 'legal',
            'missing' => $can['send'] ? EngagementInput::missing($engagement) : [],
            'opens' => ! $internal && ProjectAccess::views($user, $engagement->project),
        ];
    }

    /**
     * عقود مقدم الخدمة في صفحته الرئيسية: مشروع كل منها، وحالته وما يتبعها. وما ينتظر توقيعه يظهر فوقها.
     *
     * @return Collection<int, array{url: string, project: string, line: string, tag: string}>
     */
    public static function mine(User $user): Collection
    {
        return Engagement::where('user_id', $user->id)->where('step', '!=', 'person')->with(EngagementAccess::PEOPLE)->latest('id')->get()
            ->map(fn (Engagement $engagement): array => [
                'url' => route('engagements.show', $engagement->id), 'project' => $engagement->project->displayName(),
                'line' => implode(' ', self::state($engagement, false)['lines']), 'tag' => self::tag($engagement, false),
            ])->toBase();
    }

    /**
     * النص الذي يقرؤه هذا المستخدم على الشاشة: المسودة من حقولها، والموقّع برقمه وتاريخه.
     *
     * @return array<string, mixed>|null
     */
    private static function document(Engagement $engagement, User $user): ?array
    {
        $internal = EngagementAccess::isInternal(EngagementAccess::capacities($user, $engagement));
        $document = $engagement->step === 'draft' && $internal
            ? EngagementDocument::of($engagement) : EngagementAccess::readable($user, $engagement)?->document;

        return $document === null ? null : self::later($engagement->isDone() ? self::signed($engagement, $document) : $document);
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private static function signed(Engagement $engagement, array $document): array
    {
        $date = Document::dated($document, (string) $engagement->number, Values::date($engagement->effective_at, $document['locale']));
        $label = fn (string $key): string => __('engagements.server.facts.'.$key, [], $document['locale']);

        return array_replace($date, ['summary' => [[$label('number'), $engagement->number], [$label('effective'), $date['date']], ...$document['summary']]]);
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private static function later(array $document): array
    {
        foreach ($document['parts'] as $p => $part) {
            foreach ($part['blocks'] as $b => $block) {
                if ($block['together'] ?? false) {
                    $document['parts'][$p]['blocks'][$b]['rows'] = array_map(
                        fn (array $row): array => array_map(fn (string $cell): string => Document::isBlank($cell) ? self::LATER : $cell, $row), $block['rows']);
                }
            }
        }

        return $document;
    }

    /**
     * الملخص في مجموعات متجاورة. البيانات من EngagementFacts نفسها، فلا تختلف عنها.
     *
     * @return list<array{title: string, rows: list<array{0: string, 1: string, 2?: bool}>, proof?: bool}>
     */
    private static function groups(Engagement $engagement, bool $internal): array
    {
        $labels = array_map(fn (string $key): string => __('engagements.server.facts.'.$key), self::PERIOD);
        // مسودة عُدّلت بعد إعادتها فيها قيمة ومدة لم توافق عليهما الشركة بعد.
        $summary = EngagementAccess::isShown($engagement, $internal) ? EngagementFacts::summary($engagement) : [];
        [$period, $contract] = collect($summary)->partition(fn (array $row): bool => in_array($row[0], $labels, true));
        $manager = ['title' => self::fit('manager', $engagement), 'rows' => self::filled([
            ['name', Readable::text($engagement->project->text('manager_name'))], ['phone', $engagement->project->manager_phone, true],
        ])];
        $provider = ['title' => __('engagements.show.provider'), 'proof' => true, 'rows' => self::filled([
            ['name', $engagement->displayName()], ['email', $engagement->email, true], ['phone', $engagement->phone, true], ['checked.'.$engagement->party, self::checked($engagement)],
        ])];
        $groups = [
            ['title' => __('engagements.show.contract'), 'rows' => $contract->values()->all()],
            ['title' => __('engagements.show.period'), 'rows' => $period->values()->all()],
        ];

        return array_values(array_filter($internal ? [$provider, ...$groups] : [...$groups, $manager], fn (array $group): bool => $group['rows'] !== []));
    }

    /** من طابق رقم الهوية بوثيقتها، ومتى. صورة الهوية نفسها لا تُحفظ. */
    private static function checked(Engagement $engagement): ?string
    {
        if (! EngagementInput::isChecked($engagement->input)) {
            return null;
        }

        ['by' => $by, 'at' => $at] = $engagement->input['id_checked'];

        return implode(__('contracts.ui.details.comma'), array_filter([User::find($by)?->displayName(), EngagementFacts::date(Carbon::parse($at))]));
    }

    /**
     * @return array{key: string, title: string, lines: list<string>}
     */
    private static function state(Engagement $engagement, bool $internal): array
    {
        $key = EngagementFacts::status($engagement)['key'];
        $key = $internal || ! in_array($key, self::PREPARING, true) ? $key : 'preparing';
        [$title, $text] = __('engagements.show.state.'.($internal ? 'staff' : 'person').'.'.$key);
        $until = $internal ? null : EngagementFacts::readableUntil($engagement);
        $extra = array_filter([
            $key === 'person' && $engagement->user?->status === UserStatus::Invited ? __('engagements.show.state.inactive') : null,
            $until !== null && $until->toDateString() >= WorkingDays::today()->toDateString() ? __('engagements.show.state.readable') : null,
        ]);

        return [
            'key' => $key, 'title' => RoleTitles::fit($title, $engagement->project->manager),
            'lines' => array_map(fn (string $line): string => Project::tidy(strtr($line, self::words($engagement))), [$text, ...$extra]),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function words(Engagement $engagement): array
    {
        return [
            ':people' => EngagementFacts::people($engagement), ':since' => EngagementFacts::date($engagement->step_since ?? $engagement->updated_at),
            ':start' => (string) EngagementFacts::day($engagement->starts_on), ':end' => (string) EngagementFacts::day($engagement->ends_on),
            ':ended' => $engagement->ended_at === null ? '' : EngagementFacts::date(Carbon::parse($engagement->ended_at)),
            ':read' => (string) EngagementFacts::day(EngagementFacts::readableUntil($engagement)), ':project' => $engagement->project->mailName(),
        ];
    }

    /**
     * مقدم الخدمة يرى ما كتبه هو وحده. ملاحظات الشركة بين العاملين عليها.
     *
     * @return list<array{kind: string, body: string, by: string, date: string}>
     */
    private static function notes(Engagement $engagement, User $user, bool $internal): array
    {
        return $engagement->notes()->with('author')->latest('id')->when(! $internal, fn ($query) => $query->where('author_id', $user->id))->get()
            ->map(fn (EngagementNote $note): array => [
                'kind' => __('engagements.show.kind.'.$note->kind), 'body' => $note->body,
                'by' => implode(__('contracts.ui.details.comma'), array_filter([$note->author?->displayName(), RoleTitles::acted(__('engagements.server.roles.'.$note->role), $note->role, $note->author)])),
                'date' => EngagementFacts::time($note->created_at),
            ])->all();
    }

    private static function tag(Engagement $engagement, bool $internal): string
    {
        $status = EngagementFacts::status($engagement);

        return match (true) {
            $internal => $status['label'],
            in_array($status['key'], self::PREPARING, true) => __('engagements.show.state.preparing'),
            $status['key'] === 'person' => __('engagements.show.state.waiting'),
            default => $status['label'],
        };
    }

    /**
     * الموقّع بلغة الواجهة: الفرد باسمه المكتوب بها، وإن كان العقد بلغة أخرى.
     *
     * @return array{name: string, title: string, entity: string}
     */
    public static function signer(Engagement $engagement): array
    {
        return $engagement->step === 'person' && $engagement->isPerson()
            ? ['name' => $engagement->displayName(), 'title' => __('engagements.server.text.provider'), 'entity' => $engagement->displayName()]
            : EngagementSigning::shown($engagement);
    }

    /**
     * توقيع الشركة كما يراه مقدم الخدمة قبل توقيعه. والاسم المحفوظ بلغة العقد يظهر بلغة الواجهة إن بقي صاحبه في إعدادات الشركة.
     *
     * @return array{name: string, date: string, strokes: array<string, mixed>}|null
     */
    public static function company(Engagement $engagement): ?array
    {
        $signature = $engagement->signatureOf('company');

        if ($signature === null) {
            return null;
        }

        $same = $signature->name === config("company.{$engagement->locale}.ceo.name");

        return [
            'name' => $same ? config('company.'.app()->getLocale().'.ceo.name') : $signature->name,
            'date' => EngagementFacts::time($signature->signed_at), 'strokes' => $signature->strokes,
        ];
    }

    /** نص من ملف العرض، وفيه «مدير المشروع» و«المدير التنفيذي» بصيغة صاحب كل منهما. */
    public static function fit(string $key, Engagement $engagement): string
    {
        return RoleTitles::fit(__('engagements.show.'.$key), $engagement->project->manager);
    }

    /**
     * الثالث: هل تُكتب القيمة من اليسار، كالبريد والجوال.
     *
     * @param  list<array{0: string, 1: ?string, 2?: bool}>  $rows
     * @return list<array{0: string, 1: string, 2?: bool}>
     */
    private static function filled(array $rows): array
    {
        return array_values(array_map(
            fn (array $row): array => [__('engagements.show.'.$row[0]), ...array_slice($row, 1)],
            array_filter($rows, fn (array $row): bool => filled($row[1])),
        ));
    }
}
