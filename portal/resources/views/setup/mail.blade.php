<x-layout :title="__('portal.setup.title')" :look="$user->look()">
    <div class="stack">
        <x-heading :title="__('portal.setup.title')" step="4">
            <p class="muted">{{ __('portal.two_factor.sent_to') }} <bdi dir="ltr">{{ $user->maskedInbox() }}</bdi></p>
        </x-heading>
        <form class="stack" method="post" action="{{ route('setup.mail.verify') }}">
            @csrf
            <x-code-boxes />
            <button class="button primary wide"><span>{{ __('portal.confirm') }}</span><x-icon name="next" /></button>
        </form>
        <div class="row between">
            <a class="link" href="{{ route(in_array('app', session('setup.methods', []), true) ? 'setup.app' : 'setup.methods') }}">{{ __('portal.back') }}</a>
            <form method="post" action="{{ route('setup.mail.resend') }}">@csrf<button class="link">{{ __('portal.two_factor.resend') }}</button></form>
        </div>
    </div>
</x-layout>
