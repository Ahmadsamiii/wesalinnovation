{{-- صفحة تُفتح من رابط بلا حساب: الشعار، واللغة والمظهر، ثم المحتوى. --}}
@props(['title'])
@php($arabic = app()->getLocale() === 'ar')
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $arabic ? 'rtl' : 'ltr' }}" data-theme="{{ \App\Support\Theme::current() }}">
<x-head :title="$title">
    <link rel="stylesheet" href="{{ asset('css/shell.css') }}">
    <link rel="stylesheet" href="{{ asset('css/cards.css') }}">
    <link rel="stylesheet" href="{{ asset('css/meetings.css') }}">
</x-head>
<body class="open-page">
    <a class="skip" href="#main">{{ __('portal.skip') }}</a>
    <header class="open-top">
        <x-logo />
        <div class="open-tools">
            <a class="tool" href="{{ route('language', $arabic ? 'en' : 'ar') }}" aria-label="{{ __('portal.switch_language') }}"><x-icon name="globe" /></a>
            <x-theme />
        </div>
    </header>
    <p class="alert alert-error offline" role="alert" hidden>{{ __('portal.offline') }}</p>
    <main id="main">{{ $slot }}</main>
</body>
</html>
