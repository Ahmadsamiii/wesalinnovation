@push('head')
    <script src="{{ asset('js/contract-common.js') }}" defer></script>
    <script src="{{ asset('js/contract-text.js') }}" defer></script>
    <script src="{{ asset('js/contract-review.js') }}" defer></script>
@endpush
@php
    $t = fn (string $key): string => __('contracts.ui.review.'.$key);
    $legal = $mode === 'legal';
    $write = $canAct && ! $legal;
    $texts = ['none', 'new', 'change_title', 'write', 'new_text', 'send', 'with_notes', 'legal_help', 'legal_ready', 'count', 'clause', 'row',
        'empty', 'failed', 'action_failed', 'saved', 'saving', 'was_done', 'was_applied', 'was_sent', 'note', 'edit'];
    $data = [
        'mode' => $mode, 'version' => $version['id'], 'key' => $contract->id.'.'.$user->id.'.'.$version['id'], 'canAct' => $canAct, 'notes' => $notes,
        'help' => $help, 'approve' => $approveLabel, 'url' => route('contract.notes.store', $project), 'draft' => $legal ? route('contract.draft', $project) : null,
        'reason' => $ceoVacant && $mode === 'pm',
        'text' => collect($texts)->mapWithKeys(fn (string $key): array => [$key => __('contracts.ui.review.'.$key)]),
    ];
@endphp
<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @include('contracts._track')
    @if ($party)
        @include('contracts._party', ['locale' => $document['locale']])
    @endif
    <div class="rv with-bar">
        @include('contracts._document', ['annotate' => $write])
        <aside class="sidecol" aria-label="{{ $t('notes') }}">
            <section class="panel decision" aria-labelledby="decision-title">
                <x-panel-head icon="flag" id="decision-title" :title="__('contracts.ui.next')" />
                <p data-help>{{ $help }}</p>
                @if ($canAct)
                    <form id="decision" method="post" action="{{ $legal ? route('contract.draft.send', $project) : route('contract.review', $project) }}">
                        @csrf
                        <input type="hidden" name="step" value="{{ $contract->step }}">
                        <input type="hidden" name="version" value="{{ $version['id'] }}">
                        <input type="hidden" name="intent" value="approve" data-intent>
                        @if ($ceoVacant && in_array($mode, ['pm', 'legal'], true))
                            <div class="col" data-reason-box>@include('contracts._reason')</div>
                        @endif
                        <button class="button primary" data-main><x-icon name="check" /><x-icon name="send" /><span>{{ $approveLabel }}</span></button>
                    </form>
                @endif
                <p class="alert alert-error" role="alert" data-error hidden></p>
                @if ($legal && $canAct)
                    <a class="lk mid" href="{{ route('contract.draft', $project) }}"><x-icon name="pen" /><span>{{ $t('edit_text') }}</span></a>
                @endif
            </section>
            @if ($write)
                @include('contracts._editor')
            @endif
            <section class="panel" id="notes" aria-labelledby="notes-title" tabindex="-1">
                <x-panel-head icon="note" id="notes-title" :title="$t('notes')" />
                <p class="empty" data-empty>{{ $t($legal ? 'none_legal' : 'none') }}</p>
                <div class="notes" data-notes></div>
                <p class="vh" role="status" data-status></p>
            </section>
            <div class="row between">
                <a class="lk" href="{{ route('contract.pdf', $project) }}"><x-icon name="down" /><span>{{ __('contracts.ui.pdf') }}</span></a>
                @if (in_array('pm', App\Support\Contracts\ContractAccess::capacities($user, $contract), true))
                    <a class="lk" href="{{ route('contract.show', [$project, 'view' => 'status']) }}"><x-icon name="eye" /><span>{{ __('contracts.ui.log_link') }}</span></a>
                @endif
            </div>
        </aside>
    </div>
    @include('contracts._note')
    @if ($write)
        <button type="button" class="tool-add" data-add hidden><x-icon name="note" /><span>{{ $t('on_text') }}</span></button>
    @endif
    @if ($canAct)
        <div class="bar" data-bar>
            <a class="lk" href="#notes" aria-label="{{ $t('to_notes') }}"><x-icon name="note" /><span data-total>{{ count($notes) }}</span></a>
            @if ($legal)
                <a class="lk" data-edit href="{{ route('contract.draft', $project) }}"><x-icon name="pen" /><span>{{ $t('edit_text') }}</span></a>
            @endif
            <button class="button primary" form="decision" data-main><x-icon name="check" /><x-icon name="send" /><span>{{ $approveLabel }}</span></button>
        </div>
    @endif
    <script type="application/json" id="review-data">@json($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
</x-contract>
