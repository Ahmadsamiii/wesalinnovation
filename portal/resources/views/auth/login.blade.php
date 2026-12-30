<x-layout :title="__('portal.login.title')">
    <form class="stack tall" method="post" action="{{ route('login.store') }}" novalidate>
        @csrf
        <div class="field">
            <label for="email">{{ __('portal.login.email') }}</label>
            <input class="input" id="email" name="email" type="email" dir="ltr" autocomplete="username" required autofocus
                   value="{{ old('email') }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            <x-error field="email" id="email-error" />
        </div>
        <div class="field">
            <label for="password">{{ __('portal.login.password') }}</label>
            <input class="input" id="password" name="password" type="password" dir="ltr" autocomplete="current-password" required
                   @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
            <x-error field="password" id="password-error" />
        </div>
        <div class="row end"><a class="link" href="{{ route('password.request') }}">{{ __('portal.login.forgot') }}</a></div>
        <button class="button primary wide"><span>{{ __('portal.login.submit') }}</span><x-icon name="enter" /></button>
    </form>
</x-layout>
