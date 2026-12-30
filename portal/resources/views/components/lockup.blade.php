<div class="lockup">
    <picture>
        <source srcset="{{ asset('images/logo-white.png') }}" media="(prefers-color-scheme: dark)">
        <img src="{{ asset('images/logo.png') }}" alt="{{ __('portal.company') }}" width="160" height="53">
    </picture>
    <span aria-hidden="true"></span>
    {{-- قفل الشعار يبقى كما هو في اللغتين: الاسم بالعربية فوق الإنجليزية. --}}
    <h1 aria-label="{{ __('portal.brand') }}">
        <svg width="110" height="56" viewBox="0 0 110 56" aria-hidden="true">
            <text class="lockup-ar" direction="rtl" lang="ar" x="110" y="22.3" textLength="110" lengthAdjust="spacingAndGlyphs">بوابـــــة وصـــــال</text>
            <text class="lockup-en" direction="ltr" x="0" y="44.5" textLength="110" lengthAdjust="spacingAndGlyphs">Wesal Portal</text>
        </svg>
    </h1>
</div>
