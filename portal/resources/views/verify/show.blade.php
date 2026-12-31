<x-open-page :title="__('verify.title')">
    <section class="panel mt-end" role="status">
        <span class="mt-mark {{ $state === 'signed' ? 'ok' : '' }}"><x-icon name="{{ $state === 'signed' ? 'check' : 'doc' }}" /></span>
        <h1>{{ __('verify.state.'.$state) }}</h1>
        <p class="muted">{{ __('verify.about.'.$about, ['number' => $signedNumber]) }}</p>
        <dl class="mt-facts">
            <div><dt>{{ __('verify.fact.kind') }}</dt><dd>{{ __('verify.kind.'.$kind) }}</dd></div>
            <div><dt>{{ __('verify.fact.number') }}</dt><dd><bdi>{{ $number }}</bdi></dd></div>
            @if ($date !== null)
                <div><dt>{{ __('verify.fact.'.$dateLabel) }}</dt><dd>{{ $date }}</dd></div>
            @endif
            <div><dt>{{ __('verify.fact.code') }}</dt><dd><bdi>{{ $code }}</bdi></dd></div>
            @if ($fingerprint)
                <div><dt>{{ __('verify.fact.fingerprint') }}</dt><dd><code>{{ $fingerprint }}</code></dd></div>
            @endif
        </dl>
        @if ($fingerprint)
            <p class="muted">{{ __('verify.fingerprint_about') }}</p>
        @endif
    </section>
</x-open-page>
