@push('head')
    <script src="{{ asset('js/contract-details.js') }}" defer></script>
@endpush
@php
    $t = fn (string $key): string => __('contracts.ui.template.'.$key);
    // اسم الصيغة بلغة الواجهة، لا بلغة العقد.
    $named = fn (array $item): array => App\Support\Contracts\Templates::get($item['key'], app()->getLocale()) ?? $item;
    $picked = old('kind', collect($kinds)->firstWhere('suggested', true)['key'] ?? $kinds[0]['key']);
@endphp
<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @include('contracts._track')
    <form class="col" method="post" action="{{ route('contract.create', $project) }}">
        @csrf
        <input type="hidden" name="step" value="{{ $contract->step }}">
        <input type="hidden" name="locale" value="{{ $locale }}">
        <section class="panel" aria-labelledby="kinds-title">
            <h2 id="kinds-title">{{ $t('kinds') }}</h2>
            <div class="row between">
                <span class="muted">{{ $t('locale') }}</span>
                <span class="chips">
                    @foreach (['ar', 'en'] as $code)
                        <a class="chip" href="{{ route('contract.template', [$project, 'locale' => $code]) }}" @if ($code === $locale) aria-current="true" @endif><span>{{ $t('locales.'.$code) }}</span></a>
                    @endforeach
                </span>
            </div>
            <fieldset class="tpl">
                <legend class="vh">{{ $t('kinds') }}</legend>
                @foreach ($kinds as $kind)
                    <label>
                        <input type="radio" name="kind" value="{{ $kind['key'] }}" data-kind @checked($picked === $kind['key'])>
                        <b>{{ $named($kind)['name'] }}</b><span>{{ $named($kind)['about'] }}</span>
                        @if ($kind['suggested'])<span class="tag">{{ $t('suggested') }}</span>@endif
                    </label>
                @endforeach
            </fieldset>
        </section>
        <section class="panel" aria-labelledby="values-title">
            <h2 id="values-title">{{ $t('values') }}</h2>
            <table class="fill">
                <thead><tr><th scope="col">{{ $t('field') }}</th><th scope="col">{{ $t('value') }}</th><th scope="col">{{ $t('source') }}</th></tr></thead>
                <tbody>
                    @foreach ($values as $item)
                        @php($open = $item['value'] === null || $item['value'] === '' || $item['source'] === 'proposed' || $item['source'] === null)
                        <tr @if (! empty($item['kinds'])) data-kinds="{{ implode(' ', $item['kinds']) }}" @endif>
                            <td id="value-{{ $item['key'] }}">{{ $item['label'] }}</td>
                            <td>
                                @if ($open)
                                    <input class="input" name="values[{{ $item['key'] }}]" value="{{ old('values.'.$item['key'], $item['value']) }}" maxlength="500" aria-labelledby="value-{{ $item['key'] }}"
                                           @error('values.'.$item['key']) aria-invalid="true" aria-describedby="value-{{ $item['key'] }}-help" @enderror>
                                    @error('values.'.$item['key'])
                                        <small class="alert alert-error" id="value-{{ $item['key'] }}-help"><x-icon name="warn" /><span>{{ $message }}</span></small>
                                    @enderror
                                @else
                                    {{ \App\Support\Riyal::html($item['value']) }}
                                @endif
                            </td>
                            <td class="{{ blank($item['value']) && $item['required'] ? 'miss' : 'muted' }}" @if (blank($item['value']) && $item['required']) data-gap="{{ $t('missing') }}" data-full="{{ $t('filled') }}" @endif>
                                @if (blank($item['value']))
                                    {{ $item['required'] ? $t('missing') : '' }}
                                @elseif ($item['source'])
                                    {{ $t('sources.'.$item['source']) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="act">
                <button class="button primary"><x-icon name="doc" /><span>{{ $t('create') }}</span></button>
                @if (in_array('pm', App\Support\Contracts\ContractAccess::capacities($user, $contract), true))<a class="lk mid" href="{{ route('contract.show', [$project, 'view' => 'status']) }}"><x-icon name="eye" /><span>{{ __('contracts.ui.log_link') }}</span></a>@endif
            </div>
        </section>
    </form>
</x-contract>
