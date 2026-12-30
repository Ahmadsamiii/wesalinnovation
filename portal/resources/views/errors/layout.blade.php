<x-layout :title="__('portal.error.'.$code)">
    <div class="stack">
        <x-heading :title="__('portal.error.'.$code)" />
        <a class="button primary wide" href="{{ url('/') }}"><x-icon name="home" /><span>{{ __('portal.error.home') }}</span></a>
    </div>
</x-layout>
