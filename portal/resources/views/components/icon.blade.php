@props(['name'])
<svg class="icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" data-icon="{{ $name }}" aria-hidden="true">
@switch($name)
    @case('globe')<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>@break
    @case('moon')<path d="M20 14.500A8.500 8.500 0 0 1 9.500 4a8.500 8.500 0 1 0 10.500 10.500z"/>@break
    @case('sun')<circle cx="12" cy="12" r="4"/><path d="M12 2.500v2M12 19.500v2M2.500 12h2M19.500 12h2M5.300 5.300l1.400 1.400M17.300 17.300l1.400 1.400M5.300 18.700l1.400-1.400M17.300 6.700l1.400-1.400"/>@break
    @case('bell')<path d="M6 16.500V11a6 6 0 0 1 12 0v5.500l1.500 2h-15z"/><path d="M10 21.500h4M12 5V3"/>@break
    @case('clock')<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>@break
    @case('dash')<path d="M7 12h10"/>@break
    @case('flag')<path d="M6 21V4M6 5h12l-2.500 4L18 13H6"/>@break
    @case('phone')<path d="M5 4h4l1.500 4.500L8 10a12 12 0 0 0 6 6l1.500-2.500L20 15v4a1.500 1.500 0 0 1-1.600 1.500A15.500 15.500 0 0 1 3.500 5.600 1.500 1.500 0 0 1 5 4z"/>@break
    @case('menu')<path d="M4 7h16M4 12h16M4 17h16"/>@break
    @case('home')<path d="M4 11l8-7 8 7v9h-5.500v-6h-5v6H4z"/>@break
    @case('user')<circle cx="12" cy="8" r="4"/><path d="M4.500 20.500a7.500 7.500 0 0 1 15 0"/>@break
    @case('enter')<path d="M10 4h9v16h-9"/><path d="M3 12h11M10.500 8l4 4-4 4"/>@break
    @case('exit')<path d="M14 4H5v16h9"/><path d="M10 12h11M17.500 8l4 4-4 4"/>@break
    @case('language')<path d="M3 6h11M8.500 3.500V6M12 6c-1 4.500-4 7.500-8 9M6 9c1.200 2.500 3 4 5.500 5"/><path d="M12 21l4.500-11L21 21M13.500 17.500h6"/>@break
    @case('chevron')<path d="M6 9.500l6 6 6-6"/>@break
    @case('fold')<path d="M9.500 6l6 6-6 6"/>@break
    @case('overview')<rect x="3.500" y="3.500" width="7" height="8" rx="1.500"/><rect x="13.500" y="3.500" width="7" height="5" rx="1.500"/><rect x="3.500" y="14.500" width="7" height="6" rx="1.500"/><rect x="13.500" y="11.500" width="7" height="9" rx="1.500"/>@break
    @case('contract')<path d="M13 21H6V3h8l4 4v4"/><path d="M14 3v4h4M9 11h4M9 15h2"/><path d="M14 20.500l.600-2.600 5-5 2 2-5 5z"/>@break
    @case('route')<circle cx="6" cy="18.500" r="2.500"/><circle cx="18" cy="5.500" r="2.500"/><path d="M8.500 18.500H15a3.250 3.250 0 0 0 0-6.500H9a3.250 3.250 0 0 1 0-6.500h6.500"/>@break
    @case('box')<path d="M12 3l8.500 4.500v9L12 21l-8.500-4.500v-9z"/><path d="M3.500 7.500L12 12l8.500-4.500M12 12v9"/>@break
    @case('approve')<circle cx="12" cy="12" r="9"/><path d="M8 12.500l2.800 2.800L16 9.500"/>@break
    @case('list')<path d="M4 6.500l1.300 1.300L7.800 5M4 13l1.300 1.300 2.500-2.800M4 19.500l1.300 1.300L7.800 18M11 6.500h9M11 13h9M11 19.500h9"/>@break
    @case('folder')<path d="M3 6h6.500l2 2.500H21V19H3z"/>@break
    @case('people')<circle cx="9" cy="8" r="3.500"/><path d="M2.500 20a6.500 6.500 0 0 1 13 0M15.500 4.800a3.500 3.500 0 0 1 0 6.400M18 14.300a6.500 6.500 0 0 1 3.500 5.700"/>@break
    @case('key')<circle cx="8" cy="16" r="4.500"/><path d="M11.300 12.700L20 4M16.500 7.500l2.700 2.700"/>@break
    @case('history')<path d="M4 5v4.500h4.500"/><path d="M4.500 9.500A8.500 8.500 0 1 1 3.600 13"/><path d="M12 7.500V12l3 2"/>@break
    @case('invite')<circle cx="10" cy="8" r="3.500"/><path d="M3.500 20a6.500 6.500 0 0 1 11-4.700M18 14.500v6M15 17.500h6"/>@break
    @case('inbox')<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5l1.500 3h5L16 13h5"/>@break
    @case('template')<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7.500h8M8 12h3.500v5H8zM15 12h1M15 17h1"/>@break
    @case('up')<path d="M12 16V5M7.500 9.500L12 5l4.500 4.500"/><path d="M4 15v5h16v-5"/>@break
    @case('pay')<rect x="3" y="5.500" width="18" height="13" rx="2.500"/><path d="M3 10h18"/><path d="M13.500 14.700l1.500 1.500 2.800-3"/>@break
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
    @case('next')<path d="M4 12h16M14 6l6 6-6 6"/>@break
    @case('previous')<path d="M20 12H4M10 6l-6 6 6 6"/>@break
    @case('print')<path d="M7 8V4h10v4"/><rect x="4" y="8" width="16" height="9" rx="2.500"/><path d="M7 14h10v6H7z"/>@break
    @case('expand')<path d="M14 4h6v6M20 4l-7 7M10 20H4v-6M4 20l7-7"/>@break
    @case('copy')<rect x="8.500" y="8.500" width="12" height="12" rx="2.500"/><path d="M15.500 5.500v-.500A1.500 1.500 0 0 0 14 3.500H5A1.500 1.500 0 0 0 3.500 5v9A1.500 1.500 0 0 0 5 15.500h.500"/>@break
    @case('refresh')<path d="M20 5v5h-5"/><path d="M19.500 10A8 8 0 1 0 20 13.500"/>@break
    @case('undo')<path d="M8 5L4 9l4 4M4 9h10a6 6 0 0 1 0 12h-4"/>@break
    @case('trash')<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/>@break
    @case('pen')<path d="M4 20l1-5L16 4l4 4L9 19z"/><path d="M13.500 6.500l4 4"/>@break
    @case('doc')<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>@break
    @case('plus')<path d="M12 5v14M5 12h14"/>@break
    @case('cal')<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M8 3v4M16 3v4"/>@break
    @case('save')<path d="M5 4h11l3 3v13H5z"/><path d="M8 4v5h7V4M8 20v-6h8v6"/>@break
    @case('search')<circle cx="11" cy="11" r="6.500"/><path d="M16 16l4.500 4.500"/>@break
    @case('stop')<circle cx="12" cy="12" r="9"/><path d="M5.700 5.700l12.600 12.600"/>@break
    @case('chat')<path d="M4 5h16v11H11l-4 4v-4H4z"/><path d="M8 9.500h8M8 12.500h5"/>@break
    @case('whatsapp')<path d="M3.500 20.500l1.300-4.200A8.700 8.700 0 1 1 8 19.400z"/><path d="M9 8.300c-.300 3.700 3 7 6.700 6.700l.800-1.900-2.200-1.100-.900.900a5 5 0 0 1-2.300-2.300l.900-.900-1.100-2.200z"/>@break
    @case('lock')<rect x="5" y="10.500" width="14" height="10" rx="2"/><path d="M8.500 10.500V7.500a3.500 3.500 0 0 1 7 0v3M12 14.500v2"/>@break
    @case('plug')<path d="M9 3v5M15 3v5M6.500 8h11v3.500a5.500 5.500 0 0 1-11 0zM12 17v4"/>@break
    @case('tune')<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>@break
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
