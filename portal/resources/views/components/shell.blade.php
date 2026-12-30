{{-- هيكل صفحات البوابة: قائمة جانبية بطول الشاشة، وفوق المحتوى شريط فيه عنوان الصفحة والإشعارات والحساب. --}}
@props(['title', 'user', 'nav', 'label' => null])
@php($arabic = app()->getLocale() === 'ar')
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $arabic ? 'rtl' : 'ltr' }}" data-theme="{{ \App\Support\Theme::current() }}">
<x-head :title="$title">
    <link rel="stylesheet" href="{{ asset('css/shell.css') }}">
    <link rel="stylesheet" href="{{ asset('css/nav.css') }}">
    <link rel="stylesheet" href="{{ asset('css/cards.css') }}">
    <link rel="stylesheet" href="{{ asset('css/notices.css') }}">
    {{-- بلا defer: القائمة المطوية تُرسم مطوية من أول ظهور للصفحة. --}}
    <script src="{{ asset('js/nav.js') }}"></script>
    <script src="{{ asset('js/cards.js') }}" defer></script>
    @stack('head')
</x-head>
<body class="shell">
    <a class="skip" href="#main">{{ __('portal.skip') }}</a>
    <x-side :user="$user" :groups="$nav" :label="$label ?? __('portal.side.main')" />
    <div class="frame">
        <header class="top">
            <button class="tool side-open" type="button" popovertarget="side" aria-label="{{ __('portal.side.open') }}"><x-icon name="menu" /></button>
            <h1 id="page-title"><bdi>{{ $title }}</bdi></h1>
            <div class="tools">
                <x-theme />
                <x-bell :user="$user" />
                <x-account :user="$user" />
            </div>
        </header>
        <p class="alert alert-error offline" role="alert" hidden>{{ __('portal.offline') }}</p>
        <main id="main" aria-labelledby="page-title">{{ $slot }}</main>
    </div>
    <x-toast />
    <x-idle />
</body>
</html>
