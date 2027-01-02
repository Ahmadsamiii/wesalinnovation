<?php

return [
    'lines' => [
        'data' => [
            'The offer for :project has been approved. Next, the contract is prepared.',
            'To prepare the contract for <b>:project</b>, the <b>entity and signatory details need to be completed</b> on the contract page in the account. What came with the offer approval is already filled in for review.',
        ],
        'returned' => ['The details for the :project contract need changes.', 'The project manager returned the details for the <b>:project</b> contract with a note. After the update, <b>send them again</b>.'],
        'change_requested' => ['The client asked to change the details for the :project contract.', 'The details for the <b>:project</b> contract open for changes once they are <b>returned to the client</b> from the contract page.'],
        'request' => ['The entity details for the :project contract have arrived.', 'Review the entity details for the <b>:project</b> contract, then <b>request the contract</b>.'],
        'drafting' => ['The contract request for :project is waiting to be drafted.', 'The data for <b>:project</b> is already filled into the right template. The <b>articles need to be reviewed, then the draft sent</b>.'],
        'notes' => ['There are notes on the contract draft for :project.', 'Each note on the contract draft for <b>:project</b> appears on the text in question. Address the notes, then <b>send the updated version</b>.'],
        'pm_review' => ['The contract draft for :project is waiting for review.', 'Read the contract draft for <b>:project</b>, then <b>approve it or write notes on it</b>.'],
        'ceo_approval' => ['The contract draft for :project is waiting for approval.', '<b>Your approval :as</b> is needed. <b>:entity</b> then receives the contract draft for <b>:project</b> for review.'],
        'draft' => [
            'The contract draft for :project is ready for review.',
            'If there is a note on the contract draft for <b>:project</b>, <b>write it on the text itself</b>. If not, <b>approve the draft</b>. After approval, both parties sign the contract.',
            'A <b>PDF copy</b> of the draft is attached.',
        ],
        'approved' => [
            'The contract draft for :project has been approved.',
            'Next, the client\'s <b>authorized signatory signs</b> the contract for <b>:project</b>, then the CEO of Wesal Innovation signs.',
        ],
        'sign' => ['The contract for :project is awaiting signature.', 'The contract draft for <b>:project</b> has been approved. The client\'s <b>authorized signatory now needs to sign</b>.'],
        'ceo_sign' => ['The contract for :project is awaiting signature.', '<b>:entity</b> has signed the contract for <b>:project</b>. <b>Your signature :as</b> is needed for it to take effect.'],
        'vacant' => ['The contract for :project is stopped at the CEO signature.', 'No one holds the CEO role now. It <b>needs to be granted</b> for the contract for <b>:project</b> to be signed.'],
        'nobody' => ['The contract for :project is stopped, and no one can receive it.', 'No client account can complete the current step of the contract for <b>:project</b>. <b>A project owner needs to be added, or the signatory details corrected</b>.'],
        'signed' => [
            'Both parties have signed the contract for :project, and it is now in effect.',
            'A <b>PDF copy</b> of the signed contract for <b>:project</b> is attached, and the same copy is in the account. Next, the <b>kickoff meeting</b> is scheduled.',
        ],
        'kickoff' => [
            'Invitation to the kickoff meeting for :project.',
            'Wesal Innovation invites you to choose a suitable time for the kickoff meeting. It lasts no more than one hour.',
        ],
        'kickoff_sent_pm' => [
            'The entity has been invited to the kickoff meeting.',
            'The invitation to choose the kickoff meeting time was sent to <b>the representative of :entity on the :project project</b>. You will get a confirmation as soon as the time is chosen.',
        ],
        'kickoff_sent_ceo' => [
            'The entity has been invited to the kickoff meeting.',
            'The invitation to choose the kickoff meeting time was sent to <b>the representative of :entity on the :project project</b>, after both parties signed the contract. You will get a message when the time is chosen.',
        ],
        'r_details' => ['Reminder: the contract for :project is waiting for the entity details.', 'Preparation of the contract for <b>:project</b> starts once the <b>entity and signatory details</b> are complete.'],
        'r_activate_1' => [
            'Reminder: the account for :project is waiting to be activated.',
            'The <b>password needs to be set</b> from the button below. After that, the entity details can be completed and preparation of the contract starts.',
        ],
        'r_activate_2' => [
            'Second reminder: activating the account is the next step for the :project contract.',
            '<b>The offer is approved</b>. After activation, the <b>entity details</b> are entered from the account, and it helps to have the following ready:',
        ],
        'r_activate_3' => [
            'Final reminder: the account for :project has not been activated yet.',
            'Preparation of the contract cannot start <b>before the account is activated</b>.',
            'If activation is not possible, or the entity representative needs to change, the <b>project manager</b> can be contacted directly.',
        ],
        'r_request' => ['Reminder: the contract for :project is waiting to be requested.', 'The entity details for the <b>:project</b> contract have arrived. <b>Review them, then request the contract</b>.'],
        'r_drafting' => ['Reminder: the contract request for :project is waiting to be drafted.', 'The data for <b>:project</b> is already filled into the right template. The <b>articles need to be reviewed, then the draft sent</b>.'],
        'r_pm_review' => ['Reminder: the contract draft for :project is waiting for review.', 'Read the contract draft for <b>:project</b>, then <b>approve it or write notes on it</b>.'],
        'r_ceo_approval' => ['Reminder: the contract draft for :project is waiting for approval.', '<b>Your approval :as</b> is needed. <b>:entity</b> then receives the contract draft for <b>:project</b> for review.'],
        'r_client_review' => ['Reminder: the contract draft for :project is waiting for review.', '<b>A note can be written</b> on any text in the contract draft for <b>:project</b>, or <b>the draft can be approved</b> if there are none.'],
        'r_client_sign' => ['Reminder: the contract for :project is waiting for the client signature.', 'The contract draft for <b>:project</b> has been approved. The client\'s <b>authorized signatory now needs to sign</b>.'],
        'r_ceo_sign' => ['Reminder: the contract for :project is waiting for your signature.', '<b>:entity</b> has signed the contract for <b>:project</b>. It takes effect with <b>your signature :as</b>.'],
        'late' => ['The contract for :project is delayed.', '<b>Three reminder dates</b> have passed and the current step of the contract for <b>:project</b> is not complete. <b>Direct contact</b> is suggested.'],
    ],

    'as' => ['m' => 'as CEO', 'f' => 'as CEO', 'x' => 'as CEO'],
    'the_client' => 'The client',

    'action' => [
        'data' => 'Complete the details', 'returned' => 'Update the details', 'change_requested' => 'Open the contract page', 'request' => 'Open the entity details',
        'drafting' => 'Open the contract request', 'notes' => 'Open the notes', 'pm_review' => 'Review the draft', 'ceo_approval' => 'Open the draft',
        'draft' => 'Review the contract draft', 'approved' => 'Follow the contract', 'sign' => 'Open the signing page', 'ceo_sign' => 'Open the signing page',
        'kickoff' => 'Set the meeting time', 'kickoff_sent_pm' => 'Open the project', 'kickoff_sent_ceo' => 'Open the contract', 'vacant' => 'Open the contract track', 'nobody' => 'Open the contract track', 'signed' => 'Open the contract', 'r_details' => 'Complete the details',
        'r_activate_1' => 'Activate the account', 'r_activate_2' => 'Activate the account', 'r_activate_3' => 'Activate the account', 'r_request' => 'Open the entity details',
        'r_drafting' => 'Open the contract request', 'r_pm_review' => 'Review the draft', 'r_ceo_approval' => 'Open the draft', 'r_client_review' => 'Review the contract draft',
        'r_client_sign' => 'Open the signing page', 'r_ceo_sign' => 'Open the signing page', 'late' => 'Open the contract track', 'activate' => 'Activate the account',
    ],

    'code' => [
        'subject' => 'Code to sign the :project contract',
        'line' => 'Entering this code in the portal signs the contract for <b>:project</b> electronically. It is valid for <b>:minutes minutes</b> and works once.',
        'ignore' => 'If this code was not requested, no action is needed. The code should not be shared with anyone.',
    ],

    'data_facts' => [
        ['Entity', 'License number and national address'],
        ['Signatory', 'Name, position, email and mobile'],
        ['Attachment', 'Authorization to sign'],
    ],

    'points' => [
        'kickoff' => [
            'title' => 'Meeting goals',
            'items' => ['Introducing the project team and the role of each party', 'Reviewing the scope of work and the timeline', 'Agreeing on communication channels and how progress is followed', 'Confirming what needs to be prepared on your side'],
        ],
        'kickoff_sent_pm' => [
            'title' => 'Meeting goals',
            'items' => ['Introducing the project team and the role of each party', 'Reviewing the scope of work and the timeline', 'Agreeing on communication channels and how progress is followed', 'Confirming what needs to be prepared by the entity'],
        ],
        'kickoff_sent_ceo' => [
            'title' => 'Meeting goals',
            'items' => ['Introducing the project team and the role of each party', 'Reviewing the scope of work and the timeline', 'Agreeing on communication channels and how progress is followed', 'Confirming what needs to be prepared by the entity'],
        ],
    ],

    'fact' => [
        'note' => 'Note', 'requested_on' => 'Requested on', 'pm_note' => 'Project manager note', 'notes' => 'Number of notes', 'version' => 'Contract draft version number',
        'value' => 'Contract value', 'approved_version' => 'Approved version', 'approved_by' => 'Approved by', 'time' => 'Time', 'username' => 'Username',
        'manager' => 'Project manager', 'manager_phone' => 'Manager mobile',
        'client' => 'Entity', 'project' => 'Project', 'summary' => 'Project summary', 'days' => 'Delivery time', 'signed_for_client' => 'Signed for the entity', 'number' => 'Contract number', 'effective' => 'Effective date', 'sent_on' => 'Sent on',
        'client_signed_on' => 'Entity signed on', 'step' => 'Current step', 'waiting_on' => 'Waiting on', 'entity' => 'Entity', 'signatory' => 'Signatory',
    ],

    'and' => ', ',
    'scope' => 'Phases: :phases.',

    'grouped' => [
        'late' => 'Delayed contracts. Count: :count.', 'mixed' => 'Reminder: contracts need follow-up. Count: :count.',
        'delayed' => 'Delayed: :step', 'delayed_with' => 'Delayed: :step. With: :people',
        'many' => 'Reminder: contracts are waiting for action. Count: :count.', 'assigned' => 'Open contracts have moved to this account. Count: :count.',
        'about' => [
            'many' => 'These contracts appear on the <b>portal home page</b>, each with the step it needs.',
            'assigned' => 'These contracts appear on the <b>portal home page</b>, each with the step it needs.',
            'late' => '<b>Three reminder dates</b> have passed for the contracts below. <b>Direct contact</b> with the person they wait on is suggested.',
            'mixed' => 'The contracts that need action appear on the <b>portal home page</b>. <b>Three reminder dates</b> have passed for the delayed ones, and <b>direct contact</b> with the person they wait on is suggested.',
        ],
        'action' => 'Open the portal',
    ],

    'steps' => [
        '<b>Next steps:</b>',
        '1. <b>Complete the entity and signatory details</b> on the contract page in the account.',
        '2. <b>Review the contract draft</b> when notified that it is ready, then write notes on it or approve it.',
        '3. Both parties <b>sign the contract</b>, then the <b>kickoff meeting</b> is scheduled.',
    ],
];
