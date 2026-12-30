<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @include('contracts._track')
    <section class="panel" aria-labelledby="next-title">
        <h2 id="next-title">{{ __('contracts.ui.next') }}</h2>
        <p>{{ __($details->status === 'change_requested' ? 'contracts.ui.details.change_waiting' : 'contracts.ui.details.next_text') }}</p>
    </section>
    <section class="panel" aria-labelledby="sent-title">
        <h2 id="sent-title">{{ __('contracts.ui.details.sent_title') }}</h2>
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
