@props(['title', 'user'])
@php($arabic = app()->getLocale() === 'ar')
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $arabic ? 'rtl' : 'ltr' }}">
<x-head :title="$title"><link rel="stylesheet" href="{{ asset('css/shell.css') }}">@stack('head')</x-head>
<body class="shell">
    <a class="skip" href="#main">{{ __('portal.skip') }}</a>
    <header class="top">
        <a class="brand" href="{{ route('home') }}">
            <img src="{{ asset('images/logo.png') }}" alt="{{ __('portal.company') }}">
            <span>{{ __('portal.brand') }}</span>
        </a>
        <div class="tools">
            <a class="tool" href="{{ route('language', $arabic ? 'en' : 'ar') }}" aria-label="{{ __('portal.switch_language') }}"><x-icon name="globe" /></a>
            <details class="me">
                <summary><x-who :user="$user" /></summary>
                <div class="menu">
                    <form method="post" action="{{ route('logout') }}">@csrf<button>{{ __('portal.sign_out') }}</button></form>
                </div>
            </details>
        </div>
    </header>
    <p class="alert alert-error offline" role="alert" hidden>{{ __('portal.offline') }}</p>
    <main id="main">{{ $slot }}</main>
    <x-idle />
</body>
</html>
