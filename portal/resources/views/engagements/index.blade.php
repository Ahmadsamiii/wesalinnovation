@push('head')
    <link rel="stylesheet" href="{{ asset('css/engagements.css') }}">
@endpush
<x-legal :user="$user" :title="__('engagements.show.nav')" :about="__('engagements.ui.index.about')" :tag="__('contracts.ui.index.count', ['count' => count($cards)])" tab="engagements">
    <section class="panel" aria-label="{{ __('engagements.show.nav') }}">
        @if ($cards === [])
            <p class="muted">{{ __('engagements.ui.index.none') }}</p>
        @else
            @include('engagements._cards', ['places' => true])
        @endif
    </section>
</x-legal>
