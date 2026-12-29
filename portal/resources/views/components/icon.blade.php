@props(['name'])
<svg class="icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
@switch($name)
    @case('globe')<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>@break
    @case('mail')<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="M4 7.500l8 6 8-6"/>@break
    @case('app')<path d="M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>@break
    @case('eye')<path d="M2.500 12S6 5.500 12 5.500 21.500 12 21.500 12 18 18.500 12 18.500 2.500 12 2.500 12z"/><circle cx="12" cy="12" r="3"/>@break
    @case('check')<path d="M5 12.500l4.500 4.500L19 7.500"/>@break
    @case('warn')<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17v.100"/>@break
    @case('system-attendance')<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>@break
    @case('system-projects')<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 7v10M12 7v6M16 7v8"/>@break
    @case('system-it')<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3.5"/><path d="M5.6 5.6l3.9 3.9M14.5 14.5l3.9 3.9M18.4 5.6l-3.9 3.9M9.5 14.5l-3.9 3.9"/>@break
    @case('system-training')<path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20v17H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M4 21.5V4.5M8 7h8"/>@break
    @case('system-hr')<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><circle cx="17.5" cy="9" r="2.5"/><path d="M17.5 14.5a5 5 0 0 1 4 5"/>@break
    @case('system-internship')<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11.5V16c3 2.6 9 2.6 12 0v-4.5"/><path d="M22 9v6"/>@break
    @case('system-business')<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18"/>@break
    @case('system-finance')<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>@break
    @case('system-legal')<path d="M12 4v16M7.500 20h9M5 7h14"/><path d="M5 7l-2.500 6a2.500 2.500 0 0 0 5 0zM19 7l-2.500 6a2.500 2.500 0 0 0 5 0z"/>@break
@endswitch
</svg>
