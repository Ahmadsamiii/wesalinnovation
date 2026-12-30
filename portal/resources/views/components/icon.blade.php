@props(['name'])
<svg class="icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" data-icon="{{ $name }}" aria-hidden="true">
@switch($name)
    @case('globe')<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>@break
    @case('bell')<path d="M6 16.500V11a6 6 0 0 1 12 0v5.500l1.500 2h-15z"/><path d="M10 21.500h4M12 5V3"/>@break
    @case('mail')<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="M4 7.500l8 6 8-6"/>@break
    @case('app')<path d="M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>@break
    @case('eye')<path d="M2.500 12S6 5.500 12 5.500 21.500 12 21.500 12 18 18.500 12 18.500 2.500 12 2.500 12z"/><circle cx="12" cy="12" r="3"/>@break
    @case('close')<path d="M6.500 6.500l11 11M17.500 6.500l-11 11"/>@break
    @case('check')<path d="M5 12.500l4.500 4.500L19 7.500"/>@break
    @case('warn')<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17v.100"/>@break
    @case('send')<path d="M21 3L10 14M21 3l-7 18-4-7-7-4z"/>@break
    @case('note')<path d="M4 5h16v11H11l-4 4v-4H4z"/><path d="M12 8v5M9.500 10.500h5"/>@break
    @case('down')<path d="M12 4v11M7.500 11l4.500 4.500 4.500-4.500M5 20h14"/>@break
    @case('back')<path d="M9 7L4 12l5 5M4 12h11a5 5 0 0 1 5 5v1"/>@break
    @case('undo')<path d="M8 5L4 9l4 4M4 9h10a6 6 0 0 1 0 12h-4"/>@break
    @case('trash')<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/>@break
    @case('pen')<path d="M4 20l1-5L16 4l4 4L9 19z"/><path d="M13.500 6.500l4 4"/>@break
    @case('doc')<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>@break
    @case('plus')<path d="M12 5v14M5 12h14"/>@break
    @case('cal')<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M8 3v4M16 3v4"/>@break
    @case('save')<path d="M5 4h11l3 3v13H5z"/><path d="M8 4v5h7V4M8 20v-6h8v6"/>@break
    @case('search')<circle cx="11" cy="11" r="6.500"/><path d="M16 16l4.500 4.500"/>@break
    @case('stop')<circle cx="12" cy="12" r="9"/><path d="M5.700 5.700l12.600 12.600"/>@break
    @case('system-attendance')<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>@break
    @case('system-projects')<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 7v10M12 7v6M16 7v8"/>@break
    @case('system-it')<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3.5"/><path d="M5.6 5.6l3.9 3.9M14.5 14.5l3.9 3.9M18.4 5.6l-3.9 3.9M9.5 14.5l-3.9 3.9"/>@break
    @case('system-training')<path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20v17H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M4 21.5V4.5M8 7h8"/>@break
    @case('system-hr')<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><circle cx="17.5" cy="9" r="2.5"/><path d="M17.5 14.5a5 5 0 0 1 4 5"/>@break
    @case('system-internship')<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11.5V16c3 2.6 9 2.6 12 0v-4.5"/><path d="M22 9v6"/>@break
    @case('system-business')<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18"/>@break
    @case('system-finance')<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>@break
    @case('system-legal')<path d="M12 4v16M7.500 20h9M5 7h14"/><path d="M5 7l-2.500 6a2.500 2.500 0 0 0 5 0zM19 7l-2.500 6a2.500 2.500 0 0 0 5 0z"/>@break
    @case('system-management')<path d="M4 20h16M6 20V9l6-5 6 5v11"/><path d="M12 9.500l1 2.100 2.300.300-1.700 1.600.400 2.300-2-1.100-2 1.100.400-2.300-1.700-1.600 2.300-.300z"/>@break
    @case('system-admin')<circle cx="9" cy="8" r="3.500"/><path d="M2.500 20a6.500 6.500 0 0 1 9-6"/><circle cx="17" cy="16" r="2.300"/><path d="M17 11.500v2.200M17 18.300v2.200M20.900 13.750l-1.900 1.100M15 17.150l-1.900 1.100M20.900 18.250l-1.900-1.100M15 14.850l-1.900-1.100"/>@break
@endswitch
</svg>
