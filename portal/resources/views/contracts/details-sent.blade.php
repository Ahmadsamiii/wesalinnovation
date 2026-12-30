<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @include('contracts._track')
    <section class="panel" aria-labelledby="next-title">
        <x-panel-head icon="flag" id="next-title" :title="__('contracts.ui.next')" />
        <p>{{ __($details->status === 'change_requested' ? 'contracts.ui.details.change_waiting' : 'contracts.ui.details.next_text') }}</p>
    </section>
    <section class="panel" aria-labelledby="sent-title">
        <x-panel-head icon="system-management" id="sent-title" :title="__('contracts.ui.details.sent_title')" />
        @include('contracts._details')
        @if ($canChange ?? ($role === 'owner' && $details->status !== 'change_requested'))
            @include('contracts._ask', [
                'action' => route('contract.details.change', $project), 'icon' => 'pen', 'look' => 'pill',
                'label' => __('contracts.ui.details.change'), 'noteLabel' => __('contracts.ui.details.change_note'), 'send' => __('contracts.ui.details.change_send'),
            ])
        @endif
    </section>
    @include('contracts._seal-panel')
</x-contract>
