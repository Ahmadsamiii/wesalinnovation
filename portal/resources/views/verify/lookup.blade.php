<x-open-page :title="__('verify.title')">
    <div class="vf">
        <section class="vf-card">
            <header class="vf-banner info">
                <span class="vf-badge"><x-icon name="search" /></span>
                <div>
                    <h1>{{ __('verify.title') }}</h1>
                    <p>{{ __('verify.lookup_about') }}</p>
                </div>
            </header>
            <div class="vf-body">@include('verify._form')</div>
        </section>
        <p class="vf-note muted">{{ __('verify.privacy') }}</p>
    </div>
</x-open-page>
