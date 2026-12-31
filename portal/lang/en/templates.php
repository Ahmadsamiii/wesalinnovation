<?php

return [
    'channels' => 'Template sections',
    'channel' => ['notice' => 'Notifications', 'mail' => 'Email', 'sms' => 'Text messages', 'whatsapp' => 'WhatsApp'],
    'cancel' => 'Cancel',

    'who' => ['label' => 'Recipient', 'all' => 'All', 'clients' => 'Clients', 'staff' => 'Employees', 'managers' => 'Managers', 'specialists' => 'Specialists', 'providers' => 'Service providers'],
    'search' => 'Search',
    'find' => ['message' => 'Search by name or text', 'notice' => 'Search by name or text'],
    'show' => 'Show results',
    'status' => 'Status',
    'any_status' => 'All statuses',
    'state' => [
        'message' => ['draft' => 'Draft', 'edited' => 'Edited', 'off' => 'Off'],
        'notice' => ['draft' => 'Draft', 'edited' => 'Edited', 'off' => 'Off'],
        'with_count' => ':state (:count)',
    ],
    'found' => [
        'message' => '{1} 1 message found.|[2,*] :count messages found.',
        'notice' => '{1} 1 notification found.|[2,*] :count notifications found.',
    ],
    'none' => [
        'title' => ['message' => 'No messages match this search', 'notice' => 'No notifications match this search'],
        'about' => 'The search covers the name, the text and the recipient.',
        'elsewhere' => [
            'message' => '{1} There is 1 message outside the selected filters.|[2,*] There are :count messages outside the selected filters.',
            'notice' => '{1} There is 1 notification outside the selected filters.|[2,*] There are :count notifications outside the selected filters.',
        ],
        'widen' => ['message' => 'Search all messages', 'notice' => 'Search all notifications'],
        'reset' => ['message' => 'Show all messages', 'notice' => 'Show all notifications'],
    ],

    'general' => 'General template',
    'history' => 'Edit history',
    'to' => 'To: :name',
    'edit' => 'Edit',
    'more' => ['message' => 'Show all :count messages', 'notice' => 'Show all :count notifications'],
    'send' => 'Send',
    'on' => ['message' => 'On', 'notice' => 'On'],
    'off' => ['message' => 'Off', 'notice' => 'Off'],
    'locked' => ['message' => 'Always sent', 'notice' => 'Always sent'],
    'unconnected' => 'Sent once connected',

    'connect' => [
        'sms' => 'No text message provider is connected', 'whatsapp' => 'No WhatsApp account is connected',
        'about' => 'Templates can be prepared now. Sending starts once connected.',
    ],

    'master' => [
        'start' => 'Turn sending on',
        'stop' => 'Stop sending',
        'mail' => [
            'label' => 'Send emails',
            'ask' => 'Stop sending emails?',
            'about' => 'Emails stop for every recipient as soon as you confirm, until sending is turned back on. Notifications inside the portal continue.',
            'rest' => 'Verification codes, password recovery, activation invitations and their reminders are always sent.',
            'off' => 'Email sending is off',
            'off_about' => 'Only account messages and codes are sent. The rest stay off until sending is turned back on.',
            'stopped' => 'Email sending is now off.',
            'started' => 'Email sending is now on.',
        ],
        'notice' => [
            'label' => 'Send notifications',
            'ask' => 'Stop sending notifications?',
            'about' => 'New notifications stop for every recipient as soon as you confirm, until sending is turned back on. Emails continue.',
            'rest' => 'Earlier notifications do not change.',
            'off' => 'Notification sending is off',
            'off_about' => 'No new notifications arrive until sending is turned back on.',
            'stopped' => 'Notification sending is now off.',
            'started' => 'Notification sending is now on.',
        ],
    ],

    'publish' => [
        'label' => 'Publishing',
        'waiting' => '{0} No changes waiting to be published.|{1} 1 change saved, not published.|[2,*] :count changes saved, not published.',
        'wrong' => '{1} Publishing is blocked until 1 error is fixed.|[2,*] Publishing is blocked until :count errors are fixed.',
        'go_wrong' => 'Go to the error',
        'button' => 'Publish',
        'ask' => '{1} Publish 1 change?|[2,*] Publish :count changes?',
        'item' => ':field, :variant',
        'about' => [
            'mail' => 'The next messages use the new text. Messages already sent do not change.',
            'notice' => 'The next notifications use the new text. Earlier notifications do not change.',
            'sms' => 'The new text is used when sending starts, once connected.',
            'whatsapp' => 'The new text is used when sending starts, once connected.',
        ],
    ],

    'discard' => [
        'button' => '{1} Discard|{2} Discard both|[3,*] Discard all',
        'ask' => '{1} Discard the draft?|[2,*] Discard :count drafts?',
        'about' => '{1} The published text stays as it is. The draft cannot be recovered.|[2,*] The published text stays as it is. The drafts cannot be recovered.',
    ],

    'restore' => [
        'button' => 'Restore original texts',
        'confirm' => 'Restore originals',
        'ask' => 'Restore the original texts?',
        'nothing' => 'Every text is already the original, and there are no drafts.',
        'about' => [
            'mail' => 'All emails and the general template return to their original text as soon as you confirm.',
            'notice' => 'All notifications return to their original text as soon as you confirm.',
            'sms' => 'All text messages return to their original text as soon as you confirm.',
            'whatsapp' => 'All WhatsApp messages return to their original text as soon as you confirm.',
        ],
        'drafts' => '{1} 1 draft is deleted.|[2,*] :count drafts are deleted.',
        'edited' => [
            'message' => '{1} The published changes to 1 message are deleted.|[2,*] The published changes to :count messages are deleted.',
            'notice' => '{1} The published changes to 1 notification are deleted.|[2,*] The published changes to :count notifications are deleted.',
        ],
        'rest' => [
            'mail' => 'Copy addresses, notifications, text messages and WhatsApp stay as they are.',
            'notice' => 'Emails, text messages and WhatsApp stay as they are.',
            'sms' => 'Notifications, emails and WhatsApp stay as they are.',
            'whatsapp' => 'Notifications, emails and text messages stay as they are.',
        ],
    ],
];
