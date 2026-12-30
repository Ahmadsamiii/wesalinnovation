{{-- زر المظهر: يعرض ما سينتقل إليه، القمر في النهاري والشمس في الليلي. --}}
<a class="tool on-light" href="{{ route('theme', 'dark') }}" data-theme-to="dark" aria-label="{{ __('portal.side.dark') }}" title="{{ __('portal.side.dark') }}"><x-icon name="moon" /></a>
<a class="tool on-dark" href="{{ route('theme', 'light') }}" data-theme-to="light" aria-label="{{ __('portal.side.light') }}" title="{{ __('portal.side.light') }}"><x-icon name="sun" /></a>
