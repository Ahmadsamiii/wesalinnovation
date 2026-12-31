<?php

return [
    'lines' => [
        'legal' => [
            'The services contract for :project is waiting for approval.',
            '<b>Review the contract and its annexes</b>, then <b>approve it or return it with a note</b>. After approval it goes to the CEO for signature.',
        ],
        'ceo' => [
            'The services contract for :project is waiting for approval and signature.',
            '<b>Read the contract</b>, then <b>approve and sign it</b> in one step, or return it with a note. After that it goes to the service provider for signature.',
        ],
        'vacant' => [
            'The services contract for :project is stopped at the CEO signature.',
            'No one holds the CEO role now. It <b>needs to be granted</b> to complete the signing.',
        ],
        'returned' => [
            'The services contract for :project needs changes.',
            'The contract was returned with the note below. After the changes, <b>send it again</b>, and the new version is the one that gets signed.',
        ],
        'sign' => [
            'The services contract for :project is waiting for signature.',
            '<b>Read the contract and its annexes</b>, then <b>sign it from the account</b>. A <b>change can be requested</b> on the same page, and the contract then goes back to the project manager.',
        ],
        'signed' => [
            'The services contract for :project is fully signed and in effect.',
            'The project appears in the service provider account <b>from the start date to the end date</b>. At the actual launch, <b>record its date</b> on the contract page, and the end date follows it.',
        ],
        'signed_delivery' => [
            'The services contract for :project is fully signed and in effect.',
            'The project appears in the service provider account <b>from the start date to the end date</b>. If the end date needs to move, <b>record a new end date</b> on the contract page.',
        ],
        'copy' => [
            'Signed copy of the services contract for :project.',
            'A <b>PDF copy</b> of the contract signed by both parties is attached, and the same copy is in the account. The project appears in the account <b>from the start date to the end date</b>.',
        ],
        'cancelled' => [
            'The services contract for :project was cancelled.',
            '<b>No action is needed</b>, because the signing was not completed. For questions, <b>contact the project manager</b>.',
        ],
        'ending' => [
            'The services contract for :project ends soon.',
            'It ends on <b>:ends_on</b>, and the project closes in the service provider account the next day. If the service needs to continue, <b>create a new contract</b> from the project team page.',
            'If the actual launch date has not been recorded yet, recording it on the contract page <b>updates the end date</b>.',
        ],
        'ending_delivery' => [
            'The services contract for :project ends soon.',
            'It ends on <b>:ends_on</b>, and the project closes in the service provider account the next day.',
            'If a deliverable is still under review, or something needed from the company or the client was late, <b>record a new end date</b> on the contract page.',
        ],
        'ending_person' => [
            'The services contract for :project ends soon.',
            'It ends on <b>:ends_on</b>, and the project closes in the account the next day. The contract stays readable for <b>:read_days days</b> after that, so keep a copy of it.',
        ],
        'extended' => [
            'The end date of the services contract for :project was moved.',
            'The contract now ends on <b>:ends_on</b>, and the project stays open in the account until that day.',
        ],
        'ended' => [
            'The services contract for :project was ended early.',
            'The project is closed in the service provider account from today. The contract stays readable for <b>:read_days days</b>, so keep a copy of it. For questions, <b>contact the project manager</b>.',
        ],
        'r_draft' => [
            'Reminder: the services contract for :project is waiting for changes.',
            'The contract was returned with a note. <b>Update it and send it again</b>.',
        ],
        'r_legal' => [
            'Reminder: the services contract for :project is waiting for approval.',
            '<b>Review the contract and its annexes</b>, then <b>approve it or return it with a note</b>.',
        ],
        'r_ceo' => [
            'Reminder: the services contract for :project is waiting for approval and signature.',
            '<b>Read the contract</b>, then <b>approve and sign it</b>, or return it with a note.',
        ],
        'r_sign' => [
            'Reminder: the services contract for :project is waiting for signature.',
            '<b>Read the contract and its annexes</b>, then <b>sign it from the account</b>, or request a change.',
        ],
        'late' => [
            'The services contract for :project is delayed.',
            '<b>Three reminder dates</b> have passed and the current step is not complete. <b>Direct contact</b> is suggested.',
        ],
    ],

    'action' => [
        'legal' => 'Open the contract', 'ceo' => 'Open the contract', 'vacant' => 'Open the contract', 'returned' => 'Open the contract', 'sign' => 'Open the contract',
        'signed' => 'Open the contract', 'copy' => 'Open the contract', 'cancelled' => 'Open the contract', 'ending' => 'Open the contract', 'ending_person' => 'Open the contract', 'extended' => 'Open the contract', 'ended' => 'Open the contract',
        'r_draft' => 'Open the contract', 'r_legal' => 'Open the contract', 'r_ceo' => 'Open the contract', 'r_sign' => 'Open the contract', 'late' => 'Open the contract',
        'activate' => 'Activate the account',
    ],

    'code' => [
        'subject' => 'Signing code for the services contract for :project',
        'line' => 'Entering this code in the portal signs the contract electronically. It is valid for <b>:minutes minutes</b> and can be used once.',
        'ignore' => 'If this code arrived without a request, no action is needed. Do not share the code with anyone.',
    ],
];
