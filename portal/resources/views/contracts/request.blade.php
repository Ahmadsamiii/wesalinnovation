@php($own = $drafts || $legalVacant)
<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @include('contracts._track')
    @if ($changeNote)
        <div class="alert alert-info" role="status"><x-icon name="note" /><p><strong>{{ __('contracts.ui.details.change_asked') }}</strong> {{ $changeNote }}</p></div>
    @endif
    <section class="panel" aria-labelledby="details-title">
        <x-panel-head icon="system-management" id="details-title" :title="__('contracts.ui.details.title')" />
        @if (! $changeNote)
            <p class="alert alert-success">{{ __('contracts.ui.details.arrived') }}</p>
        @endif
        @include('contracts._details')
    </section>
    <section class="panel" aria-labelledby="request-title">
        <x-panel-head icon="inbox" id="request-title" :title="__($own ? 'contracts.ui.request.title_self' : 'contracts.ui.request.title')" />
        @include('contracts._summary', ['rows' => $summary])
        <form class="col" method="post" action="{{ route('contract.request', $project) }}">
            @csrf
            <input type="hidden" name="step" value="{{ $contract->step }}">
            @if ($legalVacant)
                <p class="alert alert-info">{{ __('contracts.ui.request.vacant') }}</p>
                <label class="field">{{ __('contracts.ui.request.reason') }}
                    <textarea class="input area" name="reason" rows="2" maxlength="1000" required @error('reason') aria-invalid="true" @enderror>{{ old('reason') }}</textarea>
                </label>
            @endif
            <label class="field">{{ __($own ? 'contracts.ui.request.note_self' : 'contracts.ui.request.note') }}
                <textarea class="input area" name="note" rows="2" maxlength="2000">{{ old('note') }}</textarea>
            </label>
            <button class="button primary"><x-icon :name="$own ? 'doc' : 'send'" /><span>{{ __($own ? 'contracts.ui.request.self' : 'contracts.ui.request.send') }}</span></button>
        </form>
        @include('contracts._ask', [
            'action' => route('contract.details.return', $project), 'icon' => 'back', 'class' => 'mid',
            'label' => __('contracts.ui.request.return'), 'noteLabel' => __('contracts.ui.request.return_note'), 'send' => __('contracts.ui.request.return_send'),
        ])
    </section>
</x-contract>
