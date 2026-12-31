<?php

namespace App\Support\Contracts;

use App\Enums\PortalSystem;
use App\Models\Contract;
use App\Models\Project;
use App\Models\ProjectPhase;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\DayFormat;
use App\Support\Readable;
use App\Support\Roles\RoleTitles;
use Carbon\CarbonInterface;

/** بيانات العقد كما تظهر في رسائله وملخصه، بلغة القارئ. */
class ContractFacts
{
    /**
     * @return list<array{string, string, string}> اسم البيان وقيمته ومفتاحه في قالب الرسالة
     */
    public static function of(Contract $contract, string $key, ?User $recipient): array
    {
        $facts = match ($key) {
            'data', 'r_activate_2' => self::needed(),
            'returned', 'change_requested' => [self::fact('note', $contract->details?->note)],
            'request' => self::details($contract),
            'drafting' => [...self::brief($contract), self::fact('requested_on', self::day($contract)), self::fact('pm_note', $contract->request_note)],
            'notes' => [self::fact('notes', (string) Notes::open($contract)->count())],
            'pm_review', 'ceo_approval', 'r_ceo_approval' => [...self::brief($contract), self::fact('version', (string) $contract->current()?->number)],
            'approved' => self::approval($contract),
            'sign' => $recipient?->isActive() ? [] : [self::fact('username', $recipient?->email)],
            'ceo_sign' => [...self::brief($contract), self::fact('signed_for_client', $contract->signatureOf('client')?->name)],
            'signed' => [self::fact('number', $contract->number), self::fact('effective', $contract->effective_at === null ? null : self::date($contract->effective_at))],
            'r_client_review' => [self::fact('sent_on', self::day($contract))],
            'r_drafting' => [self::fact('requested_on', self::day($contract))],
            'r_ceo_sign' => [...self::brief($contract), self::fact('client_signed_on', self::day($contract))],
            'r_activate_1' => [self::fact('username', $recipient?->email), self::fact('manager', $contract->project->text('manager_name'))],
            'r_activate_3' => [self::fact('manager', $contract->project->text('manager_name')),
                self::fact('manager_phone', $contract->project->manager_phone), self::fact('username', $recipient?->email)],
            'late' => [self::fact('step', self::waiting($contract)),
                self::fact('waiting_on', ContractAccess::waiting($contract)->map(fn (User $user): string => $user->displayName())->implode(__('contracts.server.place.separator')))],
            'nobody' => [self::fact('step', self::waiting($contract))],
            default => [],
        };

        return array_values(array_map(
            fn (array $fact): array => [RoleTitles::fit($fact[0], $contract->project->manager), $fact[1], $fact[2]],
            array_filter($facts, fn (array $fact): bool => filled($fact[1])),
        ));
    }

    /**
     * ملخص العقد في صفحاته: القيمة والمدة ورقم العرض، ومعها رقم العقد وتاريخ نفاذه بعد توقيعه.
     *
     * @return list<array{string, string}>
     */
    public static function summary(Contract $contract): array
    {
        $project = $contract->project;
        $locale = app()->getLocale();

        // ما وُقّع خارج البوابة لا رقم له هنا، وتاريخه وقت تسجيله لا وقت نفاذه.
        $signed = $contract->effective_at === null || $contract->isOutside() ? [] : [
            [__('contracts.server.summary.number'), (string) $contract->number],
            [__('contracts.server.summary.effective'), self::date($contract->effective_at)],
        ];

        return [
            ...$signed,
            [__('contracts.server.summary.amount'), Values::money($project->total_halalas, $locale)],
            [__('contracts.server.summary.days'), self::duration($project)],
            [__('contracts.server.summary.offer'), $project->offer_code],
        ];
    }

    /**
     * @return list<array{string, ?string, string}>
     */
    private static function details(Contract $contract): array
    {
        $details = $contract->details;

        return [
            self::fact('entity', $details?->entity_name),
            self::fact('signatory', implode(__('contracts.server.place.separator'), array_filter([$details?->signatory_name, $details?->signatory_title]))),
        ];
    }

    /**
     * @return list<array{string, ?string, string}>
     */
    private static function approval(Contract $contract): array
    {
        $event = $contract->project->events()->where('type', 'contract_client_approved')->with('user')->orderByDesc('id')->first();

        return [
            self::fact('approved_version', (string) $contract->shared()?->sharedNumber()),
            self::fact('approved_by', $event?->user?->displayName()),
            self::fact('time', $event === null ? null : self::time($event->created_at), 'approved_at'),
        ];
    }

    /**
     * الجهة والمشروع وملخصه، لمن يصوغ العقد أو يراجعه أو يعتمده أو يوقّعه من الشركة.
     *
     * @return list<array{string, ?string, string}>
     */
    private static function brief(Contract $contract): array
    {
        $project = $contract->project;

        return [
            self::fact('client', $project->client->text('name'), 'entity'),
            self::fact('project', $project->displayName()),
            self::fact('summary', self::scope($contract)),
            self::fact('days', self::duration($project)),
            self::fact('value', Values::money($project->total_halalas, app()->getLocale())),
        ];
    }

    /** ملخص المشروع من نوع عقده ومراحله المعتمدة في العرض: «تطوير منصة أو نظام رقمي، ويشمل: التحليل، والتصميم». */
    private static function scope(Contract $contract): string
    {
        $locale = app()->getLocale();
        $phases = $contract->project->phases()->orderBy('position')->get()->map(fn (ProjectPhase $phase): ?string => Readable::text($phase->text('name')))->filter();
        $kind = $contract->kind === null ? '' : Templates::get($contract->kind, $locale)['document']['label'];

        return trim(implode(' ', array_filter([
            $kind === '' ? '' : $kind.'.',
            $phases->isEmpty() ? '' : __('contract_mail.scope', ['phases' => $phases->implode(__('contract_mail.and'))]),
        ])));
    }

    /**
     * اسم الجهة وصفة من يعتمد أو يوقّع. الصفة لصاحب المنصب وحده، وغيره كالبديل ومدير النظام يخاطَب بلا صفة.
     *
     * @return array{':project': string, ':entity': string, ' :as': string}
     */
    public static function signing(Contract $contract, ?User $signer): array
    {
        $isCeo = $signer !== null
            && RoleAssignment::where(['user_id' => $signer->id, 'system' => PortalSystem::Management, 'role' => 'ceo'])->exists();

        return [
            ':project' => $contract->project->mailName(),
            ':entity' => Readable::text($contract->project->client->text('name')) ?: __('contract_mail.the_client'),
            ' :as' => $isCeo ? ' '.__('contract_mail.as.'.($signer->gender?->look() ?? 'x')) : '',
        ];
    }

    /** ما ينتظره العقد الآن أو عند خطوة تالية، بصيغة من ينجزه. */
    public static function waiting(Contract $contract, ?string $step = null): string
    {
        return RoleTitles::fit(__('contracts.server.waiting.'.($step ?? $contract->step)), $contract->project->manager);
    }

    /**
     * @return array{string, ?string, string}
     */
    private static function fact(string $label, ?string $value, ?string $key = null): array
    {
        return [__('contract_mail.fact.'.$label), Readable::text($value), $key ?? $label];
    }

    /**
     * ما يلزم تجهيزه قبل كتابة بيانات الجهة.
     *
     * @return list<array{string, string, string}>
     */
    private static function needed(): array
    {
        return array_map(fn (array $fact, string $key): array => [...$fact, $key], __('contract_mail.data_facts'), ['entity_data', 'signatory_data', 'attachment_data']);
    }

    /**
     * ما يجوز ذكره في نص أي رسالة عقد.
     *
     * @return array<string, ?string>
     */
    public static function common(Contract $contract): array
    {
        $project = $contract->project;

        return [
            'value' => Values::money($project->total_halalas, app()->getLocale()), 'days' => self::duration($project),
            'manager' => Readable::text($project->text('manager_name')), 'manager_phone' => $project->manager_phone,
        ];
    }

    private static function duration(Project $project): string
    {
        return trans_choice('contracts.server.text.working_days', $project->duration_days, ['days' => $project->duration_days]);
    }

    private static function day(Contract $contract): ?string
    {
        return $contract->step_since === null ? null : self::date($contract->step_since);
    }

    public static function date(CarbonInterface $date): string
    {
        return Values::date($date, app()->getLocale());
    }

    public static function time(CarbonInterface $date): string
    {
        $locale = app()->getLocale();

        return $date->copy()->timezone('Asia/Riyadh')->locale($locale)->isoFormat(DayFormat::moment($locale));
    }
}
