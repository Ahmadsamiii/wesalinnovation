@props(['title', 'look' => null])
@php
    $arabic = app()->getLocale() === 'ar';
    $look ??= request()->cookie(\App\Support\SignIn::LOOK_COOKIE) === 'f' ? 'f' : 'm';
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $arabic ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ $title }} | {{ __('portal.brand') }}</title>
    <link rel="icon" href="{{ asset('favicon-192.png') }}">
    <link rel="stylesheet" href="{{ asset('css/portal.css') }}">
    <script src="{{ asset('js/portal.js') }}" defer></script>
</head>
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
