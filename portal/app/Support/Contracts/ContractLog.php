<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\ProjectEvent;
use App\Support\Roles\RoleTitles;

/** سجل العقد كما يُعرض: كله للشركة، وما يخص العميل وحده للعميل بلا أسباب ولا أسماء داخلية. */
class ContractLog
{
    /** ما يظهر للعميل، وهل يظهر معه اسم من نفّذه. */
    private const CLIENT = [
        'contract_details_sent' => true, 'contract_details_returned' => false, 'contract_signing_returned' => false, 'contract_change_requested' => true,
        'contract_shared' => false, 'contract_client_notes' => true, 'contract_client_approved' => true,
        'contract_client_signed' => true, 'contract_company_signed' => true,
        'contract_seal_added' => true, 'contract_seal_replaced' => true, 'contract_seal_removed' => true,
    ];

    /** خطوات يراها العميل ولا تلزم الشركة: لها ما يقابلها في السجل نفسه. */
    private const CLIENT_ONLY = ['contract_shared'];

    /**
     * @return list<array{title: string, person: ?string, role: ?string, date: string, note: ?string, self: bool}>
     */
    public static function of(Contract $contract, bool $internal): array
    {
        return $contract->project->events()->where('type', 'like', 'contract_%')->where('type', '!=', 'contract_signed')
            ->when(! $internal, fn ($query) => $query->whereIn('type', array_keys(self::CLIENT)))
            ->when($internal, fn ($query) => $query->whereNotIn('type', self::CLIENT_ONLY))
            ->with('user')->orderBy('id')->get()
            ->map(fn (ProjectEvent $event): array => self::entry($event, $internal))->all();
    }

    /**
     * @return array{title: string, person: ?string, role: ?string, date: string, note: ?string, self: bool}
     */
    private static function entry(ProjectEvent $event, bool $internal): array
    {
        $meta = $event->meta ?? [];
        $role = $meta['role'] ?? null;
        $named = $internal || self::CLIENT[$event->type];
        // ملاحظة الإعادة والتعديل كُتبت بين العميل ومدير مشروعه. أسباب التجاوز داخلية.
        $shared = in_array($event->type, ['contract_details_returned', 'contract_signing_returned', 'contract_change_requested'], true);

        return [
            'title' => RoleTitles::acted(__('contracts.server.log.'.substr($event->type, strlen('contract_')), ['version' => $meta['version'] ?? '', 'count' => $meta['count'] ?? '']), $role, $event->user),
            'person' => $named ? $event->user?->displayName() : null,
            'role' => $named && $role !== null ? RoleTitles::acted(__('contracts.server.roles.'.$role), $role, $event->user) : null,
            'date' => ContractFacts::time($event->created_at),
            'note' => $internal || $shared ? $meta['reason'] ?? null : null,
            'self' => $internal && ($meta['self'] ?? false),
        ];
    }
}
