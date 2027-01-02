@props(['user', 'now'])
@php($locale = app()->getLocale())
{{-- صورة المرأة أو الرجل للزينة. من لم يُسجل جنسه تبقى بطاقته بلا صورة. --}}
@php($photo = $user->gender?->look())
{{-- للبطاقة صورتها العريضة welcome، وحتى تُضاف تظهر صورة الدخول. --}}
@php($file = $photo ? 'images/'.(is_file(public_path('images/welcome-'.$photo.'.jpg')) ? 'welcome-' : 'login-').$photo.'.jpg' : null)
@php([$wide, $tall] = $file ? getimagesize(public_path($file)) : [0, 0])
@if ($photo)
    @push('head')
        <script src="{{ asset('js/scene-core.js') }}" defer></script>
        <script src="{{ asset('js/scene-halo-data.js') }}" defer></script>
        <script src="{{ asset('js/scene-halo.js') }}" defer></script>
        <script src="{{ asset('js/scene.js') }}" defer></script>
    @endpush
@endif
<section @class(['hero', 'with-photo' => $photo])>
    @if ($photo)<img src="{{ \App\Support\PublicImage::url($file) }}" alt="" aria-hidden="true" width="{{ $wide }}" height="{{ $tall }}" loading="eager">@endif
    @if ($photo)<canvas data-scene="welcome-{{ $photo }}" aria-hidden="true"></canvas>@endif
    <h2>{{ __('portal.home.welcome', ['name' => \Illuminate\Support\Str::before($user->displayName(), ' ')]) }}</h2>
    <p data-day="{{ $now->format('Y-m-d') }}"><x-icon name="cal" /><span>{{ $now->locale($locale)->isoFormat(\App\Support\DayFormat::full()) }}</span></p>
    <p class="clock"><x-icon name="clock" /><span>{{ __('portal.home.riyadh') }}</span> <bdi data-clock="{{ $locale }}">{{ $now->locale($locale)->isoFormat(\App\Support\DayFormat::time(true)) }}</bdi></p>
</section>
