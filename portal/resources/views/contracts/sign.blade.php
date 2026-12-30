@push('head')
    <script src="{{ asset('js/contract-common.js') }}" defer></script>
    <script src="{{ asset('js/contract-sign.js') }}" defer></script>
@endpush
@php($t = fn (string $key): string => __('contracts.ui.sign.'.$key))
<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @if ($party === 'company')
        <p class="alert alert-info">{{ $t('other_signed') }}</p>
    @endif
    @include('contracts._track')
    <div class="two">
        <section class="panel" aria-labelledby="pad-title">
            <x-panel-head icon="pen" id="pad-title" :title="$t($party)" />
            <noscript><p class="alert alert-error">{{ $t('scripts') }}</p></noscript>
            <form class="col" id="sign-form" method="post" action="{{ route('contract.sign.store', $project) }}" data-key="sign.{{ $contract->id }}.{{ $user->id }}.{{ $version['id'] }}">
                @csrf
                <input type="hidden" name="step" value="{{ $contract->step }}">
                <input type="hidden" name="version" value="{{ $version['id'] }}">
                @if ($party === 'company')<input type="hidden" name="seal" value="{{ App\Support\Contracts\ClientSeal::mark($contract) }}">@endif
                <input type="hidden" name="strokes" value="{{ old('strokes') }}">
                <div class="pad">
                    <svg viewBox="0 0 420 170" role="img" aria-label="{{ $t('pad') }}" data-pad><g class="ink"></g></svg>
                    <span class="hint" aria-hidden="true">{{ $t('hint') }}</span>
                </div>
                <div class="sgn">
                    <label>{{ $t('width') }} <input type="range" min="2" max="8" step="1" value="4" data-width></label>
                    <button type="button" class="lk" data-undo><x-icon name="undo" /><span>{{ $t('undo') }}</span></button>
                    <button type="button" class="lk" data-clear><x-icon name="trash" /><span>{{ $t('clear') }}</span></button>
                </div>
                <p class="alert alert-error" role="alert" data-sign-error data-empty="{{ $t('empty') }}" data-full="{{ $t('full') }}" hidden></p>
                <label class="check"><input class="ok" type="checkbox" name="consent" value="1" required @checked(old('consent'))>{{ $t('consent') }}</label>
                <button class="button primary"><x-icon name="pen" /><span>{{ $t('submit') }}</span></button>
                <p class="muted small">{{ $t('code_next') }}</p>
            </form>
        </section>
        <div class="col">
            @if ($other)
                <section class="panel" aria-labelledby="other-title">
                    <x-panel-head icon="check" id="other-title" :title="$t($party === 'company' ? 'client' : 'company')" />
                    @include('contracts._strokes', ['strokes' => $other['strokes'], 'name' => $other['name']])
                    <p class="muted">{{ $other['name'] }}{{ __('contracts.ui.details.comma') }}{{ $other['date'] }}</p>
                    @include('contracts._seal-seen')
                </section>
            @endif
            @include('contracts._seal-panel')
            <section class="panel" aria-labelledby="signer-title">
                <x-panel-head icon="user" id="signer-title" :title="$t('signer')" />
                @include('contracts._summary', ['rows' => [[$t('name'), $signer['name']], [$t('position'), $signer['title']], [$t('entity'), $signer['entity']]]])
            </section>
            <section class="panel" aria-labelledby="contract-title">
                <x-panel-head icon="contract" id="contract-title" :title="$t('contract')" />
                @include('contracts._summary', ['rows' => $summary])
                <a class="lk mid" href="{{ route('contract.read', $project) }}"><x-icon name="doc" /><span>{{ __('contracts.ui.read') }}</span></a>
            </section>
        </div>
    </div>
</x-contract>
