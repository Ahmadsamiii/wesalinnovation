@props(['name'])
<svg class="icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
@switch($name)
    @case('globe')<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>@break
    @case('mail')<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="M4 7.500l8 6 8-6"/>@break
    @case('app')<path d="M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>@break
    @case('eye')<path d="M2.500 12S6 5.500 12 5.500 21.500 12 21.500 12 18 18.500 12 18.500 2.500 12 2.500 12z"/><circle cx="12" cy="12" r="3"/>@break
    @case('check')<path d="M5 12.500l4.500 4.500L19 7.500"/>@break
    @case('warn')<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17v.100"/>@break
@endswitch
</svg>
