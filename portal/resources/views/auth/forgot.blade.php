<x-layout :title="__('portal.reset.title')">
    <div class="stack">
        <x-heading :title="__('portal.reset.title')" />
        @if (session('sent_to'))
            <p><bdi dir="ltr">{{ session('sent_to') }}</bdi> <a class="link" href="{{ route('password.request') }}"><x-icon name="pen" /><span>{{ __('portal.reset.change') }}</span></a></p>
            <p class="alert alert-success" role="status"><x-icon name="check" /><span>{{ __('portal.reset.sent', ['minutes' => config('portal.reset_minutes')]) }}</span></p>
            <p class="muted">{{ __('portal.reset.lost_phone') }}</p>
            <a class="button secondary wide" href="{{ route('login') }}"><x-icon name="previous" /><span>{{ __('portal.back') }}</span></a>
        @else
            <form class="stack tall" method="post" action="{{ route('password.email') }}" novalidate>
                @csrf
                <div class="field">
                    <label for="email">{{ __('portal.login.email') }}</label>
                    <input class="input" id="email" name="email" type="email" dir="ltr" autocomplete="username" required autofocus
                           value="{{ old('email') }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    <x-error field="email" id="email-error" />
                </div>
                <button class="button primary wide"><x-icon name="send" /><span>{{ __('portal.reset.send') }}</span></button>
                <div class="row"><a class="link" href="{{ route('login') }}"><x-icon name="previous" /><span>{{ __('portal.back') }}</span></a></div>
            </form>
        @endif
    </div>
</x-layout>
