<x-layout :title="__('portal.setup.title')" :look="auth()->user()->gender->look()">
    <div class="stack">
        <x-heading :title="__('portal.setup.title')" step="3">
            <p class="muted">{{ __('portal.method.app') }}</p>
        </x-heading>
        <p>{{ __('portal.setup.app_hint') }}</p>
        <div class="qr" role="img" aria-label="{{ __('portal.setup.qr_label') }}">{!! $qr !!}</div>
        <div class="key">
            <span class="muted">{{ __('portal.setup.key') }}</span>
            <code dir="ltr" id="key">{{ $key }}</code>
            <button type="button" class="link" hidden data-copy="key" data-done="{{ __('portal.setup.copied') }}" data-failed="{{ __('portal.setup.copy_failed') }}"><x-icon name="copy" /><span>{{ __('portal.setup.copy_key') }}</span></button>
        </div>
        <form class="stack" method="post" action="{{ route('setup.app.verify') }}">
            @csrf
            <x-code-boxes />
            <button class="button primary wide"><span>{{ __('portal.confirm') }}</span><x-icon name="next" /></button>
        </form>
        <div class="row"><a class="link" href="{{ route('setup.methods') }}"><x-icon name="previous" /><span>{{ __('portal.back') }}</span></a></div>
    </div>
</x-layout>
