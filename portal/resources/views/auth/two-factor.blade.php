<x-layout :title="__('portal.two_factor.title')" :look="$user->look()">
    <div class="stack">
        <x-heading :title="__('portal.two_factor.title')">
            @switch($method->value)
                @case('mail')<p class="muted">{{ __('portal.two_factor.sent_to') }} <bdi dir="ltr">{{ $user->maskedInbox() }}</bdi></p>@break
                @case('app')<p class="muted">{{ __('portal.two_factor.from_app') }}</p>@break
                @default<p class="muted">{{ __('portal.two_factor.backup_hint') }}</p>
            @endswitch
        </x-heading>
        <form class="stack tall" method="post" action="{{ route('two-factor.verify') }}">
            @csrf
            @if ($method->value === 'backup')
                <label class="vh" for="backup-code">{{ __('portal.two_factor.backup_label') }}. {{ __('portal.two_factor.auto') }}</label>
                <input class="input code" id="backup-code" name="code" type="text" inputmode="numeric" autocomplete="off" dir="ltr" maxlength="12" data-length="8" autofocus
                       @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                <x-error field="code" id="code-error" />
            @else
                <x-code-boxes />
            @endif
            <button class="button primary wide"><span>{{ __('portal.confirm') }}</span><x-icon name="next" /></button>
        </form>
        <div class="row between">
            @if ($user->needsSetup() || ! $user->isStaff())
                <a class="link" href="{{ route('login') }}"><x-icon name="previous" /><span>{{ __('portal.back') }}</span></a>
            @else
                <a class="link" href="{{ route('two-factor.options') }}"><x-icon name="app" /><span>{{ __('portal.two_factor.other') }}</span></a>
            @endif
            @if ($method->value === 'mail')
                <form method="post" action="{{ route('two-factor.resend') }}">@csrf<button class="link"><x-icon name="refresh" /><span>{{ __('portal.two_factor.resend') }}</span></button></form>
            @endif
        </div>
    </div>
</x-layout>
