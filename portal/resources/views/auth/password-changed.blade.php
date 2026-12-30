<x-layout :title="__('portal.reset.changed')">
    <div class="stack">
        <p class="alert alert-success" role="status"><x-icon name="check" /><span>{{ __('portal.reset.changed') }}</span></p>
        <p class="muted">{{ __('portal.reset.changed_note') }}</p>
        <a class="button primary wide" href="{{ route('login') }}"><span>{{ __('portal.sign_in') }}</span><x-icon name="enter" /></a>
    </div>
</x-layout>
