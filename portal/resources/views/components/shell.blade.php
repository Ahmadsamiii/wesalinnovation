@props(['title', 'user'])
@php($arabic = app()->getLocale() === 'ar')
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $arabic ? 'rtl' : 'ltr' }}">
<x-head :title="$title"><link rel="stylesheet" href="{{ asset('css/shell.css') }}"><link rel="stylesheet" href="{{ asset('css/notices.css') }}">@stack('head')</x-head>
<body class="shell">
    <a class="skip" href="#main">{{ __('portal.skip') }}</a>
    <header class="top">
        <a class="brand" href="{{ route('home') }}">
            <picture>
                <source srcset="{{ asset('images/logo-white.png') }}" media="(prefers-color-scheme: dark)">
                <img src="{{ asset('images/logo.png') }}" alt="{{ __('portal.company') }}" width="160" height="53">
            </picture>
            <span>{{ __('portal.brand') }}</span>
        </a>
        <div class="tools">
            <a class="tool" href="{{ route('language', $arabic ? 'en' : 'ar') }}" aria-label="{{ __('portal.switch_language') }}"><x-icon name="globe" /></a>
            <x-bell :user="$user" />
            <details class="me">
                <summary><x-who :user="$user" /></summary>
                <div class="menu">
                    {{-- على الجوال لا يتسع الشريط للاسم، فيظهر هنا. --}}
                    <p aria-hidden="true"><strong>{{ $user->displayName() }}</strong><span class="muted">{{ $user->displayTitle() }}</span></p>
                    <form method="post" action="{{ route('logout') }}">@csrf<button>{{ __('portal.sign_out') }}</button></form>
                </div>
            </details>
        </div>
    </header>
    <p class="alert alert-error offline" role="alert" hidden>{{ __('portal.offline') }}</p>
    <main id="main">{{ $slot }}</main>
    <x-toast />
    <x-idle />
</body>
</html>
