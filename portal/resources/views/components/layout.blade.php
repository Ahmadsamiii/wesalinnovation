@props(['title', 'look' => null])
@php
    $arabic = app()->getLocale() === 'ar';
    $look ??= request()->cookie(\App\Support\SignIn::LOOK_COOKIE) === 'f' ? 'f' : 'm';
    $tall = 'images/login-'.$look.'-tall.jpg';
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $arabic ? 'rtl' : 'ltr' }}" data-theme="{{ \App\Support\Theme::current() }}">
<x-head :title="$title">
    <script src="{{ asset('js/scene-core.js') }}" defer></script>
    <script src="{{ asset('js/scene-halo-data.js') }}" defer></script>
    <script src="{{ asset('js/scene-halo.js') }}" defer></script>
    <script src="{{ asset('js/scene.js') }}" defer></script>
</x-head>
<body>
    <a class="skip" href="#main">{{ __('portal.skip') }}</a>
    <div class="picture picture-{{ $look }}" aria-hidden="true">
        <picture>
            {{-- الجوال يحمّل الصورة الطولية وحدها، وتملأ شاشته كلها. --}}
            @if (is_file(public_path($tall)))<source media="(max-width:820px) and (orientation:portrait)" srcset="{{ \App\Support\PublicImage::url($tall) }}" width="896" height="1536">@endif
            <img src="{{ \App\Support\PublicImage::url('images/login-'.$look.'.jpg') }}" alt="">
        </picture>
        <span></span>
        <canvas data-scene="login-{{ $look }}"></canvas>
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
