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
                <button class="button primary wide">{{ __('portal.link.again') }}</button>
            </form>
            <a class="button secondary wide" href="{{ route('login') }}">{{ __('portal.sign_in') }}</a>
        @else
            <a class="button primary wide" href="{{ route('password.request') }}">{{ __('portal.link.again') }}</a>
        @endif
    </div>
</x-layout>
