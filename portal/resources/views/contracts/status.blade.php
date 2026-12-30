@push('head')
    <script src="{{ asset('js/contract-common.js') }}" defer></script>
@endpush
@php($t = fn (string $key): string => __('contracts.ui.status.'.$key))
<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @if (! empty($changeNote))
        <div class="alert alert-info" role="status"><x-icon name="note" /><p><strong>{{ __('contracts.ui.details.change_asked') }}</strong> {{ $changeNote }}</p></div>
    @endif
    {{-- من وقّع لا يبقى رسم توقيعه في المتصفح. --}}
    @if (! $canAct)<span data-signed="{{ $contract->id }}" hidden></span>@endif
    @include('contracts._track')
    <div class="two flip">
        <section class="panel" aria-labelledby="log-title">
            <x-panel-head icon="history" id="log-title" :title="$t('log')" />
            <ul class="list">
                @forelse ($log as $item)
                    <li>
                        <div>
                            <strong>{{ $item['title'] }}</strong>
                            <p class="muted">{{ implode(__('contracts.ui.details.comma'), array_filter([$item['person'] ?? null, $item['role'] ?? null])) }}</p>
                            @if (! empty($item['note']))<p class="q">{{ \App\Support\Riyal::typed($item['note']) }}</p>@endif
                            @if (! empty($item['self']))<span class="tag soft">{{ $t('self') }}</span>@endif
                        </div>
                        <span class="muted">{{ $item['date'] }}</span>
                    </li>
                @empty
                    <li class="muted">{{ $t('no_log') }}</li>
                @endforelse
            </ul>
        </section>
        <div class="col">
            @if ($next)
                <section class="panel" aria-labelledby="next-title">
                    <x-panel-head icon="flag" id="next-title" :title="__('contracts.ui.next')" />
                    <p>{{ $next['text'] }}</p>
                    @if (! empty($next['url']))
                        <a class="button primary" href="{{ $next['url'] }}"><x-icon :name="$next['icon'] ?? 'doc'" /><span>{{ $next['label'] }}</span></a>
                    @endif
                    @if ($canReopen)
                        @include('contracts._ask', [
                            'action' => route('contract.sign.return', $project), 'icon' => 'back', 'look' => 'pill', 'about' => $t('reopen_about'),
                            'label' => $t('reopen'), 'noteLabel' => __('contracts.ui.request.return_note'), 'send' => __('contracts.ui.request.return_send'),
                        ])
                    @endif
                </section>
            @endif
            @include('contracts._seal-panel')
            @if ($outside)
                <section class="panel" aria-labelledby="signed-title">
                    <x-panel-head icon="approve" id="signed-title" :title="$t('signed')" />
                    <p>{{ $t('outside') }}</p>
                </section>
            @endif
            @if ($download)
                <section class="panel" aria-labelledby="signed-title">
                    <x-panel-head icon="approve" id="signed-title" :title="$t('signed')" />
                    <p>{{ $t('signed_about') }}</p>
                    <a class="pill" href="{{ route('contract.pdf', $project) }}"><x-icon name="down" /><span>{{ __('contracts.ui.pdf') }}</span></a>
                </section>
            @endif
            @if (! empty($summary))
                <section class="panel" aria-labelledby="summary-title">
                    <x-panel-head icon="list" id="summary-title" :title="__('contracts.ui.summary')" />
                    @include('contracts._summary', ['rows' => $summary])
                </section>
            @endif
        </div>
    </div>
    @if (! empty($details))
        <section class="panel" aria-labelledby="details-title">
            <x-panel-head icon="system-management" id="details-title" :title="__('contracts.ui.details.title')" />
            @include('contracts._details')
            @if ($canReturn ?? false)
                @include('contracts._ask', [
                    'action' => route('contract.details.return', $project), 'icon' => 'back', 'look' => 'pill',
                    'label' => __('contracts.ui.request.return'), 'noteLabel' => __('contracts.ui.request.return_note'), 'send' => __('contracts.ui.request.return_send'),
                ])
            @endif
        </section>
    @endif
</x-contract>
