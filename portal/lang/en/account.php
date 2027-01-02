<?php

// Account settings: data, security and preferences.
return [
    'title' => 'Account settings',
    'menu' => ['settings' => 'Account settings', 'support' => 'Technical support'],
    'hero' => [
        'last_login' => 'Last sign in',
        'first' => 'This is your first sign in',
        'status' => 'Account status',
        'open' => 'Open tickets',
    ],
    'data' => [
        'locked' => 'Read only',
        'name' => 'Name',
        'name_en' => 'English name',
        'email' => 'Email',
        'phone' => 'Mobile',
        'birth_date' => 'Date of birth',
        'national_id' => 'National ID',
        'job_title' => 'Position',
        'department' => 'Department',
        'kind' => 'Account type',
        'joined' => 'Joined on',
        'roles' => 'Roles',
        'none' => 'Not recorded',
    ],
    'personal' => ['title' => 'Personal information', 'about' => 'Your details as recorded in the portal. Your email is the one you sign in with.'],
    'work' => ['title' => 'Work information', 'about' => 'Your department, position and roles in the portal.'],
    'kind' => ['staff' => 'Wesal employee', 'client' => 'Client representative', 'provider' => 'Service provider'],
    'edit' => [
        'title' => 'Does anything in your details need to change?',
        'about' => 'Details are not edited here. Send a ticket that says what to change, and technical support reviews it. You get the reply in the portal.',
        'button' => 'Ticket to change my details',
    ],
    'security' => [
        'title' => 'Security',
        'about' => 'The ways you verify when you sign in.',
        'mail' => 'A code sent to your email',
        'app' => 'Authenticator app',
        'codes' => 'Recovery codes left',
        'on' => 'On',
        'off' => 'Off',
        'help' => 'To change how you verify, or if you lost a device, send a ticket to technical support.',
        'help_button' => 'Ask for help signing in',
    ],
    'prefs' => [
        'title' => 'Preferences',
        'about' => 'The language of the portal.',
    ],
    'tickets' => [
        'title' => 'My technical support tickets',
        'about' => 'Your latest tickets and where they stand.',
        'none' => 'No tickets yet.',
        'all' => 'All tickets',
        'new' => 'New ticket',
    ],
];
