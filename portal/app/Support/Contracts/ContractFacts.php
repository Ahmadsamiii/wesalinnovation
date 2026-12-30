<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\User;
use Carbon\CarbonInterface;

/** بيانات العقد كما تظهر في رسائله وملخصه، بلغة القارئ. */
class ContractFacts
{
    /**
     * @return list<array{string, string}>
     */
    public static function of(Contract $contract, string $key, ?User $recipient): array
    {
        $facts = match ($key) {
            'data' => __('contract_mail.data_facts'),
            'returned', 'change_requested' => [self::fact('note', $contract->details?->note)],
            'request' => self::details($contract),
            'drafting' => [self::fact('requested_on', self::day($contract)), self::fact('pm_note', $contract->request_note)],
            'notes' => [self::fact('notes', (string) Notes::open($contract)->count())],
            'pm_review', 'ceo_approval' => [self::fact('version', (string) $contract->current()?->number), ...self::money($contract)],
            'approved' => self::approval($contract),
            'sign' => $recipient?->isActive() ? [] : [self::fact('username', $recipient?->email)],
            'ceo_sign' => [self::client($contract), ...self::money($contract), self::fact('signed_for_client', $contract->signatureOf('client')?->name)],
            'signed' => [self::fact('number', $contract->number), self::fact('effective', $contract->effective_at === null ? null : self::date($contract->effective_at))],
            'r_client_review' => [self::fact('sent_on', self::day($contract))],
            'r_drafting' => [self::fact('requested_on', self::day($contract))],
            'r_ceo_sign' => [self::fact('client_signed_on', self::day($contract))],
            'r_activate_1' => [self::fact('username', $recipient?->email), self::fact('manager', $contract->project->text('manager_name'))],
            'r_activate_2' => __('contract_mail.data_facts'),
            'r_activate_3' => [self::fact('manager', $contract->project->text('manager_name')),
                self::fact('manager_phone', $contract->project->manager_phone), self::fact('username', $recipient?->email)],
            'late' => [self::fact('step', __('contracts.server.waiting.'.$contract->step)),
                self::fact('waiting_on', ContractAccess::waiting($contract)->map(fn (User $user): string => $user->displayName())->implode(__('contracts.server.place.separator')))],
            'nobody' => [self::fact('step', __('contracts.server.waiting.'.$contract->step))],
            default => [],
        };

        return array_values(array_filter($facts, fn (array $fact): bool => filled($fact[1])));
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
            [__('contracts.server.summary.days'), trans_choice('contracts.server.text.working_days', $project->duration_days, ['days' => $project->duration_days])],
            [__('contracts.server.summary.offer'), $project->offer_code],
        ];
    }

    /**
     * @return list<array{string, ?string}>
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
     * @return list<array{string, ?string}>
     */
    private static function approval(Contract $contract): array
    {
        $event = $contract->project->events()->where('type', 'contract_client_approved')->with('user')->orderByDesc('id')->first();

        return [
            self::fact('approved_version', (string) $contract->shared()?->sharedNumber()),
            self::fact('approved_by', $event?->user?->displayName()),
            self::fact('time', $event === null ? null : self::time($event->created_at)),
        ];
    }

    /**
     * @return list<array{string, string}>
     */
    private static function money(Contract $contract): array
    {
        return [self::fact('value', Values::money($contract->project->total_halalas, app()->getLocale()))];
    }

    /**
     * @return array{string, ?string}
     */
    private static function client(Contract $contract): array
    {
        return self::fact('client', $contract->project->client->text('name'));
    }

    /** الإنجليزية بلا حرف عربي: ما كُتب بالعربية وحدها لا يظهر فيها. */
    private static function fact(string $label, ?string $value): array
    {
        $hidden = app()->getLocale() === 'en' && preg_match('/\p{Arabic}/u', (string) $value) === 1;

        return [__('contract_mail.fact.'.$label), $hidden ? null : $value];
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

        return $date->copy()->timezone('Asia/Riyadh')->locale($locale)->isoFormat($locale === 'ar' ? 'D MMMM YYYY، h:mm a' : 'D MMMM YYYY, h:mm A');
    }
}
