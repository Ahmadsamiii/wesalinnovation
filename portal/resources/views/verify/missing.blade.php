<x-open-page :title="__('verify.missing')">
    <div class="vf">
        <section class="vf-card">
            <header class="vf-banner bad">
                <span class="vf-badge"><x-icon name="warn" /></span>
                <div>
                    <h1>{{ __('verify.missing') }}</h1>
                    <p>{{ __('verify.missing_about') }}</p>
                </div>
            </header>
            <div class="vf-body">@include('verify._form', ['value' => $code ?? ''])</div>
        </section>
        <p class="vf-note muted">{{ __('verify.privacy') }}</p>
    </div>
</x-open-page>
