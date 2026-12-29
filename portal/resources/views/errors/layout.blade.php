<x-layout :title="__('portal.error.'.$code)">
    <div class="stack">
        <x-heading :title="__('portal.error.'.$code)" />
        <a class="button primary wide" href="{{ url('/') }}">{{ __('portal.error.home') }}</a>
    </div>
</x-layout>
