@push('head')
    <script src="{{ asset('js/contract-common.js') }}" defer></script>
    <script src="{{ asset('js/contract-draft.js') }}" defer></script>
@endpush
@php
    $t = fn (string $key, array $with = []): string => __('contracts.ui.draft.'.$key, $with);
    $at = collect($parts)->search(fn (array $item): bool => $item['key'] === $part['key']);
    $go = fn (string $key): string => route('contract.draft', [$project, 'part' => $key]);
    $here = collect($notes)->where('part', $part['key']);
    $name = fn (array $item): string => $item['label'] === $item['title'] ? $item['title'] : $item['label'].': '.$item['title'];
@endphp
<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @include('contracts._track')
    @if ($party)
        @include('contracts._party', ['locale' => $document['locale']])
    @endif
    <div class="two">
        <section class="panel" aria-labelledby="part-title">
            <h2 id="part-title">{{ $name($parts[$at]) }}</h2>
            @if ($here->isNotEmpty())
                <div class="col">
                    <p class="alert alert-info">{{ $t('waiting_notes') }}</p>
                    @foreach ($here as $note)
                        <div class="note">
                            <p class="muted">{{ $note['author']['name'] }}{{ __('contracts.ui.details.comma') }}{{ $note['place'] }}</p>
                            <blockquote @class(['q', 'edit' => $note['kind'] === 'edit'])>{{ \App\Support\Riyal::typed(collect($note['segments'])->pluck('q')->implode("\n")) }}</blockquote>
                            <p class="t">{{ \App\Support\Riyal::typed($note['body']) }}</p>
                        </div>
                    @endforeach
                </div>
            @endif
            <form class="col" id="part-form" method="post" autocomplete="off" action="{{ route('contract.draft.save', $project) }}" data-save="{{ route('contract.draft.save', $project) }}"
                  data-here="{{ $go($part['key']) }}" data-key="draft.{{ $contract->id }}.{{ $user->id }}.{{ $version['id'] }}.{{ $part['key'] }}">
                @csrf
                <input type="hidden" name="step" value="{{ $contract->step }}">
                {{-- زر الإدخال من لوحة المفاتيح يحفظ المادة ولا يرسل العقد. --}}
                <button class="vh" tabindex="-1" aria-hidden="true">{{ $t('save') }}</button>
                @include('contracts._restored')
                @include('contracts._part-editor', ['locale' => $document['locale'], 'live' => true])
                @include('contracts._unsaved')
                @if ($ceoVacant)
                    @include('contracts._reason')
                @endif
                <div class="act">
                    <button class="button primary" formaction="{{ route('contract.draft.send', $project) }}"><x-icon name="send" /><span>{{ $sendLabel ?? $landing }}</span></button>
                    <button class="lk mid" formnovalidate><x-icon name="save" /><span>{{ $t('save') }}</span></button>
                </div>
            </form>
            <nav class="pager" aria-label="{{ $t('articles') }}">
                @if ($at > 0)<a class="lk" href="{{ $go($parts[$at - 1]['key']) }}" rel="prev"><x-icon name="previous" /><span>{{ $t('previous') }}: {{ $parts[$at - 1]['title'] }}</span></a>@endif
                @if ($at < count($parts) - 1)<a class="lk" href="{{ $go($parts[$at + 1]['key']) }}" rel="next"><span>{{ $t('following') }}: {{ $parts[$at + 1]['title'] }}</span><x-icon name="next" /></a>@endif
            </nav>
        </section>
        <div class="col stick">
            <section class="panel" aria-labelledby="parts-title">
                <h2 id="parts-title">{{ $t('articles') }}</h2>
                <p class="alert alert-info">{{ $t('locked') }}</p>
                @if ($headBlank)
                    <p class="alert alert-info">{{ $t('head_blank') }}</p>
                    <a class="lk mid" href="{{ route('contract.template', [$project, 'locale' => $document['locale']]) }}"><x-icon name="pen" /><span>{{ $t('head_fill') }}</span></a>
                @endif
                <ul class="parts">
                    @foreach ($parts as $item)
                        <li><a href="{{ $go($item['key']) }}" @if ($item['key'] === $part['key']) aria-current="page" @endif>
                            <span>{{ $name($item) }}</span>
                            @if ($item['open'] > 0)
                                <span class="tag soft"><x-icon name="note" /> {{ $item['open'] }}</span>
                            @elseif ($item['blank'])
                                <span class="tag miss">{{ $t('blank') }}</span>
                            @elseif ($item['key'] !== $part['key'])
                                <x-icon name="check" />
                            @endif
                        </a></li>
                    @endforeach
                </ul>
                <a class="lk mid" href="{{ route('contract.read', $project) }}"><x-icon name="eye" /><span>{{ __('contracts.ui.preview') }}</span></a>
                @if (count($notes) > 0)
                    <a class="lk mid" href="{{ route('contract.show', $project) }}"><x-icon name="note" /><span>{{ $t('show_notes') }}</span></a>
                @endif
                @if (in_array('pm', App\Support\Contracts\ContractAccess::capacities($user, $contract), true))<a class="lk mid" href="{{ route('contract.show', [$project, 'view' => 'status']) }}"><x-icon name="doc" /><span>{{ __('contracts.ui.log_link') }}</span></a>@endif
            </section>
        </div>
    </div>
    @include('contracts._leave', ['live' => true])
</x-contract>
