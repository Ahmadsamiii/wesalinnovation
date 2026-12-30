@push('head')
    <script src="{{ asset('js/contract-common.js') }}" defer></script>
    <script src="{{ asset('js/signature-ink.js') }}" defer></script>
    <script src="{{ asset('js/signature-photo.js') }}" defer></script>
    <script src="{{ asset('js/contract-sign.js') }}" defer></script>
@endpush
@php($t = fn (string $key): string => __('contracts.ui.sign.'.$key))
<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @if ($party === 'company')
        <p class="alert alert-info">{{ App\Models\Project::tidy(strtr($t('other_signed'), App\Support\Contracts\ContractFacts::signing($contract, $user))) }}</p>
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
                <input type="hidden" name="image" disabled>
                @include('contracts._signing')
                <p class="alert alert-error" role="alert" data-sign-error data-empty="{{ $t('empty') }}" data-empty-photo="{{ $t('photo_empty') }}" data-full="{{ $t('full') }}" hidden></p>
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
                    <p class="muted"><bdi>{{ $other['name'] }}</bdi>{{ __('contracts.ui.details.comma') }}{{ $other['date'] }}</p>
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
