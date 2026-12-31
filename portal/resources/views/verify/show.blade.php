@php
    $tone = ['signed' => 'good', 'draft' => 'info', 'ended' => 'info', 'cancelled' => 'warn'][$state];
    $icon = ['signed' => 'check', 'draft' => 'doc', 'ended' => 'clock', 'cancelled' => 'warn'][$state];
@endphp
<x-open-page :title="__('verify.title')">
    <div class="vf">
        <section class="vf-card">
            <header class="vf-banner {{ $tone }}">
                <span class="vf-badge"><x-icon name="{{ $icon }}" /></span>
                <div>
                    <h1>{{ __('verify.state.'.$state) }}</h1>
                    <p>{{ __('verify.about.'.$about, ['number' => $signedNumber]) }}</p>
                </div>
            </header>
            <dl class="vf-rows">
                <div class="vf-row"><x-icon name="contract" /><div><dt>{{ __('verify.fact.kind') }}</dt><dd>{{ __('verify.kind.'.$kind) }}</dd></div></div>
                @if ($number !== null)
                    <div class="vf-row"><x-icon name="list" /><div><dt>{{ __('verify.fact.number') }}</dt><dd><bdi>{{ $number }}</bdi></dd></div></div>
                @endif
                @if ($date !== null)
                    <div class="vf-row"><x-icon name="cal" /><div><dt>{{ __('verify.fact.'.$dateLabel) }}</dt><dd>{{ $date }}</dd></div></div>
                @endif
                <div class="vf-row"><x-icon name="key" /><div><dt>{{ __('verify.fact.code') }}</dt><dd><bdi>{{ $code }}</bdi></dd></div></div>
            </dl>
            @if ($fingerprint)
                <div class="vf-print">
                    <p class="vf-print-head"><x-icon name="lock" /><span>{{ __('verify.fact.fingerprint') }}</span></p>
                    <code>{{ $fingerprint }}</code>
                    <small class="muted">{{ __('verify.fingerprint_about') }}</small>
                </div>
            @endif
        </section>
        <div class="vf-again">
            <h2>{{ __('verify.another') }}</h2>
            @include('verify._form')
        </div>
        <p class="vf-note muted">{{ __('verify.privacy') }}</p>
    </div>
</x-open-page>
