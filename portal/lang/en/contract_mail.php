<?php

return [
    'lines' => [
        'data' => [
            'The offer for :project has been approved. Next, the contract is prepared.',
            'To prepare the contract, the entity and signatory details need to be completed on the contract page in the account. What came with the offer approval is already filled in for review.',
        ],
        'returned' => ['The details for the :project contract need changes.', 'The project manager returned the details with a note. Update them and send them again.'],
        'change_requested' => ['The client asked to change the details for the :project contract.', 'The details open for changes once they are returned to the client from the contract page.'],
        'request' => ['The entity details for the :project contract have arrived.', 'Review the details, then request the contract.'],
        'drafting' => ['The contract request for :project is waiting to be drafted.', 'The project data is already filled into the right template. The articles need to be reviewed, then the draft sent.'],
        'notes' => ['There are notes on the contract draft for :project.', 'Each note appears on the text in question. Address the notes, then send the updated version.'],
        'pm_review' => ['The contract draft for :project is waiting for review.', 'Read the draft, then approve it or write notes on it.'],
        'ceo_approval' => ['The contract draft for :project is waiting for approval.', 'Once approved, the draft goes to the client for review.'],
        'draft' => [
            'The contract draft for :project is ready for review.',
            'If there is a note, write it on the text itself. If not, approve the draft. After approval, both parties sign the contract.',
            'A PDF copy of the draft is attached.',
        ],
        'approved' => [
            'The contract draft for :project has been approved.',
            'Next, the client\'s authorized signatory signs, then the CEO of Wesal Innovation signs.',
        ],
        'sign' => ['The contract for :project is awaiting signature.', 'The draft has been approved. The client\'s authorized signatory now needs to sign.'],
        'ceo_sign' => ['The contract for :project is awaiting signature.', 'The client has signed. The CEO signature is needed for the contract to take effect.'],
        'vacant' => ['The contract for :project is stopped at the CEO signature.', 'No one holds the CEO role now. It needs to be granted for signing to finish.'],
        'nobody' => ['The contract for :project is stopped, and no one can receive it.', 'No client account can complete this step. A project owner needs to be added, or the signatory details corrected.'],
        'signed' => [
            'Both parties have signed the contract for :project, and it is now in effect.',
            'A PDF copy of the signed contract is attached, and the same copy is in the account. Next, the kickoff meeting is scheduled.',
        ],
        'r_details' => ['Reminder: the contract for :project is waiting for the entity details.', 'Contract preparation starts once the entity and signatory details are complete.'],
        'r_request' => ['Reminder: the contract for :project is waiting to be requested.', 'The entity details have arrived. Review them, then request the contract.'],
        'r_drafting' => ['Reminder: the contract request for :project is waiting to be drafted.', 'The project data is already filled into the right template. The articles need to be reviewed, then the draft sent.'],
        'r_pm_review' => ['Reminder: the contract draft for :project is waiting for review.', 'Read the draft, then approve it or write notes on it.'],
        'r_ceo_approval' => ['Reminder: the contract draft for :project is waiting for approval.', 'Once approved, the draft goes to the client for review.'],
        'r_client_review' => ['Reminder: the contract draft for :project is waiting for review.', 'A note can be written on any text, or the draft can be approved if there are none.'],
        'r_client_sign' => ['Reminder: the contract for :project is waiting for the client signature.', 'The draft has been approved. The client\'s authorized signatory now needs to sign.'],
        'r_ceo_sign' => ['Reminder: the contract for :project is waiting for the CEO signature.', 'The client has signed. The contract takes effect once the CEO signs.'],
        'late' => ['The contract for :project is delayed.', 'Three reminder dates have passed and the step is not complete. Direct contact is suggested.'],
    ],

    'action' => [
        'data' => 'Complete the details', 'returned' => 'Update the details', 'change_requested' => 'Open the contract page', 'request' => 'Open the entity details',
        'drafting' => 'Open the contract request', 'notes' => 'Open the notes', 'pm_review' => 'Review the draft', 'ceo_approval' => 'Open the draft',
        'draft' => 'Review the contract draft', 'approved' => 'Follow the contract', 'sign' => 'Open the signing page', 'ceo_sign' => 'Open the signing page',
        'vacant' => 'Open the contract track', 'nobody' => 'Open the contract track', 'signed' => 'Open the signed contract', 'r_details' => 'Complete the details', 'r_request' => 'Open the entity details',
        'r_drafting' => 'Open the contract request', 'r_pm_review' => 'Review the draft', 'r_ceo_approval' => 'Open the draft', 'r_client_review' => 'Review the contract draft',
        'r_client_sign' => 'Open the signing page', 'r_ceo_sign' => 'Open the signing page', 'late' => 'Open the contract track', 'activate' => 'Activate the account',
    ],

    'code' => [
        'subject' => 'Code to sign the :project contract',
        'line' => 'Entering this code in the portal signs the contract for :project electronically.',
        'life' => 'The code is valid for :minutes minutes and works once.',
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
        'client' => 'Client', 'signed_for_client' => 'Signed for the client', 'number' => 'Contract number', 'effective' => 'Effective date', 'sent_on' => 'Sent on',
        'client_signed_on' => 'Client signed on', 'step' => 'Current step', 'waiting_on' => 'Waiting on', 'entity' => 'Entity', 'signatory' => 'Signatory',
    ],

    'grouped' => [
        'late' => 'Delayed contracts. Count: :count.', 'mixed' => 'Reminder: contracts need follow-up. Count: :count.',
        'about_late' => 'Three reminder dates have passed for the delayed contracts. Direct contact with the person they wait on is suggested.',
        'delayed' => 'Delayed: :step', 'delayed_with' => 'Delayed: :step. With: :people',
        'many' => 'Reminder: contracts are waiting for action. Count: :count.', 'assigned' => 'Open contracts have moved to this account. Count: :count.',
        'about' => 'These contracts appear on the portal home page, each with the step it needs.', 'action' => 'Open the portal',
    ],

    'steps' => [
        'Next steps:',
        '1. Complete the entity and signatory details on the contract page in the account.',
        '2. Review the contract draft when notified that it is ready, then write notes on it or approve it.',
        '3. Both parties sign the contract, then the kickoff meeting is scheduled.',
    ],
];
