<?php

return [
    'lines' => [
        'data' => [
            'The offer for :project has been approved. Next, the contract is prepared.',
            'To prepare the contract for :project, the entity and signatory details need to be completed on the contract page in the account. What came with the offer approval is already filled in for review.',
        ],
        'returned' => ['The details for the :project contract need changes.', 'The project manager returned the details for the :project contract with a note. Update them and send them again.'],
        'change_requested' => ['The client asked to change the details for the :project contract.', 'The details for the :project contract open for changes once they are returned to the client from the contract page.'],
        'request' => ['The entity details for the :project contract have arrived.', 'Review the entity details for the :project contract, then request the contract.'],
        'drafting' => ['The contract request for :project is waiting to be drafted.', 'The data for :project is already filled into the right template. The articles need to be reviewed, then the draft sent.'],
        'notes' => ['There are notes on the contract draft for :project.', 'Each note on the contract draft for :project appears on the text in question. Address the notes, then send the updated version.'],
        'pm_review' => ['The contract draft for :project is waiting for review.', 'Read the contract draft for :project, then approve it or write notes on it.'],
        'ceo_approval' => ['The contract draft for :project is waiting for approval.', 'Once approved, the contract draft for :project goes to the client for review.'],
        'draft' => [
            'The contract draft for :project is ready for review.',
            'If there is a note on the contract draft for :project, write it on the text itself. If not, approve the draft. After approval, both parties sign the contract.',
            'A PDF copy of the draft is attached.',
        ],
        'approved' => [
            'The contract draft for :project has been approved.',
            'Next, the client\'s authorized signatory signs the contract for :project, then the CEO of Wesal Innovation signs.',
        ],
        'sign' => ['The contract for :project is awaiting signature.', 'The contract draft for :project has been approved. The client\'s authorized signatory now needs to sign.'],
        'ceo_sign' => ['The contract for :project is awaiting signature.', 'The client has signed the contract for :project. The CEO signature is needed for it to take effect.'],
        'vacant' => ['The contract for :project is stopped at the CEO signature.', 'No one holds the CEO role now. It needs to be granted for the contract for :project to be signed.'],
        'nobody' => ['The contract for :project is stopped, and no one can receive it.', 'No client account can complete the current step of the contract for :project. A project owner needs to be added, or the signatory details corrected.'],
        'signed' => [
            'Both parties have signed the contract for :project, and it is now in effect.',
            'A PDF copy of the signed contract for :project is attached, and the same copy is in the account. Next, the kickoff meeting is scheduled.',
        ],
        'r_details' => ['Reminder: the contract for :project is waiting for the entity details.', 'Preparation of the contract for :project starts once the entity and signatory details are complete.'],
        'r_activate_1' => [
            'Reminder: the account for :project is waiting to be activated.',
            'This is a reminder to set the password from the button below. After that, the entity details can be completed and preparation of the contract starts.',
        ],
        'r_activate_2' => [
            'Second reminder: activating the account is the next step for the :project contract.',
            'This is a reminder that the offer is approved. After activation, the entity details are entered from the account, and it helps to have the following ready:',
        ],
        'r_activate_3' => [
            'Final reminder: the account for :project has not been activated yet.',
            'This is the last reminder about this, and preparation of the contract cannot start before activation.',
            'If activation is not possible, or the entity representative needs to change, the project manager can be contacted directly.',
        ],
        'r_request' => ['Reminder: the contract for :project is waiting to be requested.', 'The entity details for the :project contract have arrived. Review them, then request the contract.'],
        'r_drafting' => ['Reminder: the contract request for :project is waiting to be drafted.', 'The data for :project is already filled into the right template. The articles need to be reviewed, then the draft sent.'],
        'r_pm_review' => ['Reminder: the contract draft for :project is waiting for review.', 'Read the contract draft for :project, then approve it or write notes on it.'],
        'r_ceo_approval' => ['Reminder: the contract draft for :project is waiting for approval.', 'Once approved, the contract draft for :project goes to the client for review.'],
        'r_client_review' => ['Reminder: the contract draft for :project is waiting for review.', 'A note can be written on any text in the contract draft for :project, or the draft can be approved if there are none.'],
        'r_client_sign' => ['Reminder: the contract for :project is waiting for the client signature.', 'The contract draft for :project has been approved. The client\'s authorized signatory now needs to sign.'],
        'r_ceo_sign' => ['Reminder: the contract for :project is waiting for the CEO signature.', 'The client has signed the contract for :project. It takes effect once the CEO signs.'],
        'late' => ['The contract for :project is delayed.', 'Three reminder dates have passed and the current step of the contract for :project is not complete. Direct contact is suggested.'],
    ],

    'action' => [
        'data' => 'Complete the details', 'returned' => 'Update the details', 'change_requested' => 'Open the contract page', 'request' => 'Open the entity details',
        'drafting' => 'Open the contract request', 'notes' => 'Open the notes', 'pm_review' => 'Review the draft', 'ceo_approval' => 'Open the draft',
        'draft' => 'Review the contract draft', 'approved' => 'Follow the contract', 'sign' => 'Open the signing page', 'ceo_sign' => 'Open the signing page',
        'vacant' => 'Open the contract track', 'nobody' => 'Open the contract track', 'signed' => 'Open the contract', 'r_details' => 'Complete the details',
        'r_activate_1' => 'Activate the account', 'r_activate_2' => 'Activate the account', 'r_activate_3' => 'Activate the account', 'r_request' => 'Open the entity details',
        'r_drafting' => 'Open the contract request', 'r_pm_review' => 'Review the draft', 'r_ceo_approval' => 'Open the draft', 'r_client_review' => 'Review the contract draft',
        'r_client_sign' => 'Open the signing page', 'r_ceo_sign' => 'Open the signing page', 'late' => 'Open the contract track', 'activate' => 'Activate the account',
    ],

    'fresh_link' => 'The link works for :hours hours and only once, and replaces the previous link.',

    'code' => [
        'subject' => 'Code to sign the :project contract',
        'line' => 'Entering this code in the portal signs the contract for :project electronically. It is valid for :minutes minutes and works once.',
        'ignore' => 'If this code was not requested, no action is needed. The code should not be shared with anyone.',
    ],

    'data_facts' => [
        ['Entity', 'License number and national address'],
        ['Signatory', 'Name, position, email and mobile'],
        ['Attachment', 'Authorization to sign'],
    ],

    'fact' => [
        'note' => 'Note', 'requested_on' => 'Requested on', 'pm_note' => 'Project manager note', 'notes' => 'Number of notes', 'version' => 'Version',
        'value' => 'Contract value', 'approved_version' => 'Approved version', 'approved_by' => 'Approved by', 'time' => 'Time', 'username' => 'Username',
        'manager' => 'Project manager', 'manager_phone' => 'Manager mobile',
        'client' => 'Client', 'signed_for_client' => 'Signed for the client', 'number' => 'Contract number', 'effective' => 'Effective date', 'sent_on' => 'Sent on',
        'client_signed_on' => 'Client signed on', 'step' => 'Current step', 'waiting_on' => 'Waiting on', 'entity' => 'Entity', 'signatory' => 'Signatory',
    ],

    'grouped' => [
        'late' => 'Delayed contracts. Count: :count.', 'mixed' => 'Reminder: contracts need follow-up. Count: :count.',
        'delayed' => 'Delayed: :step', 'delayed_with' => 'Delayed: :step. With: :people',
        'many' => 'Reminder: contracts are waiting for action. Count: :count.', 'assigned' => 'Open contracts have moved to this account. Count: :count.',
        'about' => [
            'many' => 'These contracts appear on the portal home page, each with the step it needs.',
            'assigned' => 'These contracts appear on the portal home page, each with the step it needs.',
            'late' => 'Three reminder dates have passed for the contracts below. Direct contact with the person they wait on is suggested.',
            'mixed' => 'The contracts that need action appear on the portal home page. Three reminder dates have passed for the delayed ones, and direct contact with the person they wait on is suggested.',
        ],
        'action' => 'Open the portal',
    ],

    'steps' => [
        'Next steps:',
        '1. Complete the entity and signatory details on the contract page in the account.',
        '2. Review the contract draft when notified that it is ready, then write notes on it or approve it.',
        '3. Both parties sign the contract, then the kickoff meeting is scheduled.',
    ],
];
