@props(['title', 'look' => null])
@php
    $arabic = app()->getLocale() === 'ar';
    $look ??= request()->cookie(\App\Support\SignIn::LOOK_COOKIE) === 'f' ? 'f' : 'm';
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $arabic ? 'rtl' : 'ltr' }}" data-theme="{{ \App\Support\Theme::current() }}">
<x-head :title="$title" />
<body>
    <a class="skip" href="#main">{{ __('portal.skip') }}</a>
    <div class="picture picture-{{ $look }}" aria-hidden="true">
        <img src="{{ asset('images/login-'.$look.'.jpg') }}" alt="">
        <span></span>
    </div>
    <header class="actions">
        <a class="round" href="{{ route('language', $arabic ? 'en' : 'ar') }}" aria-label="{{ __('portal.switch_language') }}">
            <x-icon name="globe" />
        </a>
    </header>
    <main id="main" class="column">
        <section class="card">
            <x-lockup />
            <p class="alert alert-error offline" role="alert" hidden>{{ __('portal.offline') }}</p>
            @if (session('notice'))
                <p class="alert alert-info" role="status">{{ session('notice') }}</p>
            @endif
            {{ $slot }}
        </section>
    </main>
    @auth
        <x-idle />
    @endauth
</body>
</html>
