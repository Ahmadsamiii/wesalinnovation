<x-layout :title="__('portal.link.title')">
    <div class="stack">
        <x-heading :title="__('portal.link.title')"><p class="muted">{{ __('portal.link.body') }}</p></x-heading>
        @if ($purpose->value === 'invite')
            <p>{{ __('portal.link.invite') }}</p>
            <form class="stack" method="post" action="{{ route('activate.resend') }}">
                @csrf
                <label class="field">{{ __('portal.link.client_email') }}
                    <input class="input" type="email" name="email" autocomplete="email" dir="ltr" required>
                </label>
                <button class="button primary wide"><x-icon name="send" /><span>{{ __('portal.link.again') }}</span></button>
            </form>
            <a class="button secondary wide" href="{{ route('login') }}"><span>{{ __('portal.sign_in') }}</span><x-icon name="enter" /></a>
        @else
            <a class="button primary wide" href="{{ route('password.request') }}"><x-icon name="send" /><span>{{ __('portal.link.again') }}</span></a>
        @endif
    </div>
</x-layout>
