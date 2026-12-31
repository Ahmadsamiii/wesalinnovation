<?php

namespace App\Mail;

use App\Models\Contract;
use App\Models\Project;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\ContractFacts;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/** رسالة واحدة تجمع عقود شخص: ما ينتظره، وما تأخر عند غيره، أو مهام انتقلت إليه مع دور جديد. */
class ReminderMail extends PortalMail
{
    /**
     * @param  Collection<int, Contract>  $contracts
     * @param  'many'|'late'|'mixed'|'assigned'  $key
     * @param  Collection<int, Contract>  $late
     */
    public function __construct(
        public readonly Collection $contracts,
        public readonly string $key,
        public readonly ?string $activation = null,
        public readonly Collection $late = new Collection,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title());
    }

    public function template(): string
    {
        return 'contracts.'.$this->key;
    }

    protected function words(): array
    {
        return ['count' => $this->contracts->count() + $this->late->count()];
    }

    public function copied(): bool
    {
        return $this->activation === null;
    }

    /** تجمع عقودًا من مشاريع مختلفة، وقائمتها في الصفحة الرئيسية. */
    public function notice(): array
    {
        return [
            'kind' => 'contract', 'project' => null, 'title' => $this->title(), 'place' => null,
            'action' => __('notices.contracts'), 'path' => route('home', [], false), 'once' => $this->once(),
        ];
    }

    /** خبر التأخر وحده يُعاد حتى يصل بريده، وهو حدث واحد. التذكير بما ينتظره حدث جديد كل مرة. */
    private function once(): ?string
    {
        return $this->key !== 'late' ? null : 'late-'.md5($this->late->map(
            fn (Contract $contract): string => $contract->id.'-'.$contract->step.'-'.$contract->step_since?->timestamp
        )->sort()->implode(','));
    }

    protected function body(): array
    {
        return [
            'title' => $this->title(),
            'lines' => [__('contract_mail.grouped.about.'.$this->key)],
            'facts' => [
                ...$this->contracts->map(fn (Contract $contract): array => [
                    Project::tidy($contract->project->mailName()), ContractFacts::waiting($contract),
                ])->values(),
                ...$this->late->map(fn (Contract $contract): array => [Project::tidy($contract->project->mailName()), self::delay($contract)])->values(),
            ],
            'actionUrl' => $this->activation ?? route('home'),
            'actionLabel' => __($this->activation === null ? 'contract_mail.grouped.action' : 'contract_mail.action.activate'),
            'note' => $this->activation === null ? null : __('projects.mail.link_life', ['hours' => config('portal.invite_hours')]),
        ];
    }

    private function title(): string
    {
        return __('contract_mail.grouped.'.$this->key, $this->words());
    }

    /** الخطوة المتأخرة ومن هي عنده. */
    private static function delay(Contract $contract): string
    {
        $people = ContractAccess::waiting($contract)->map(fn (User $user): string => $user->displayName())->implode(__('contracts.server.place.separator'));

        return __('contract_mail.grouped.'.($people === '' ? 'delayed' : 'delayed_with'), [
            'step' => ContractFacts::waiting($contract), 'people' => $people,
        ]);
    }
}
