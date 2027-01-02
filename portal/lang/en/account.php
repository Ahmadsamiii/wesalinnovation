<?php

// Account settings: data, security and preferences.
return [
    'title' => 'Account settings',
    'menu' => ['settings' => 'Account settings', 'support' => 'Support'],
    'hero' => [
        'last_login' => 'Last sign in',
        'first' => 'This is your first sign in',
        'status' => 'Account status',
        'open' => 'Open requests',
    ],
    'data' => [
        'title' => 'My details',
        'about' => 'Your account details as recorded in the portal.',
        'locked' => 'Read only',
        'name' => 'Name',
        'name_en' => 'English name',
        'email' => 'Sign in email',
        'inbox' => 'Message email',
        'phone' => 'Mobile',
        'job_title' => 'Job title',
        'department' => 'Department',
        'kind' => 'Account type',
        'roles' => 'Roles',
        'none' => 'Not recorded',
    ],
    'kind' => ['staff' => 'Wesal employee', 'client' => 'Client representative', 'provider' => 'Service provider'],
    'edit' => [
        'title' => 'Does anything in your details need to change?',
        'about' => 'Details are not edited here. Send a request that says what to change, and the system administrator reviews it. You get the reply in the portal.',
        'button' => 'Request a change to my details',
    ],
    'security' => [
        'title' => 'Security',
        'about' => 'The ways you verify when you sign in.',
        'mail' => 'A code sent to your email',
        'app' => 'Authenticator app',
        'codes' => 'Recovery codes left',
        'on' => 'On',
        'off' => 'Off',
        'help' => 'To change how you verify, or if you lost a device, send a request to support.',
        'help_button' => 'Ask for help signing in',
    ],
    'prefs' => [
        'title' => 'Preferences',
        'about' => 'The language of the portal.',
    ],
    'tickets' => [
        'title' => 'My support requests',
        'about' => 'Your latest requests and where they stand.',
        'none' => 'No requests yet.',
        'all' => 'All requests',
        'new' => 'New request',
    ],
];
