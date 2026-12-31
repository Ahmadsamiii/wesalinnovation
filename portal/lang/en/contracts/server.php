<?php

return [
    'fields' => [
        'project' => 'Project', 'offer' => 'Offer number', 'approved' => 'Offer approval date', 'client' => 'Entity name',
        'creg' => 'License or registration number', 'caddr' => 'National address', 'csign' => 'Authorized signatory', 'ctitle' => 'Signatory position',
        'cauth' => 'Authorization to sign', 'cmail' => 'Signatory email', 'cphone' => 'Signatory mobile', 'crep' => 'Project representative',
        'pm' => 'Project manager', 'amount' => 'Contract value', 'amountw' => 'Value in words', 'days' => 'Delivery time',
        'venue' => 'Event venue', 'edate' => 'Event date', 'count' => 'Number of participants', 'sessions' => 'Number of days and hours',
        'attend' => 'Minimum attendance for a certificate', 'postpone' => 'Notice to postpone', 'rounds' => 'Revision rounds', 'support' => 'Support period',
        'hosting' => 'Hosting location', 'response' => 'Response time for reports', 'review' => 'Time to review deliverables', 'pay' => 'Payment period',
        'rate' => 'Delay compensation rate', 'cap' => 'Compensation limit', 'liab' => 'Liability limit', 'cure' => 'Time to correct a breach',
        'notice' => 'Termination notice', 'conf' => 'Confidentiality after the contract', 'amicable' => 'Amicable settlement period', 'city' => 'City of the competent court',
    ],

    'auth_types' => [
        'board' => 'Board resolution', 'poa' => 'Power of attorney', 'register' => 'Commercial register',
        'bylaws' => 'Articles of association or bylaws', 'letter' => 'Authorization letter', 'other' => 'Other document',
    ],

    'roles' => [
        'client' => 'Project representative', 'signatory' => 'Authorized signatory', 'pm' => 'Project manager',
        'legal' => 'Legal affairs', 'ceo' => 'Chief Executive Officer', 'admin' => 'System administrator',
    ],

    'place' => [
        'data' => 'Contract details', 'parties' => 'Parties', 'preamble' => 'Preamble', 'article' => 'Article :number', 'annex' => 'Annex :number',
        'clause' => ', clause :number', 'separator' => ', ',
    ],

    'text' => [
        'blank' => '(Write the value here)',
        'auto_date' => '(filled in automatically at signing)',
        'money' => '⃁ :amount',
        'working_days' => '{1} 1 working day|[2,*] :days working days',
        'numbered' => 'no. :number', 'dated' => 'dated :date', 'draft' => 'Draft',
        'draft_file' => 'Contract draft, version :number.pdf', 'signed_file' => 'Signed contract :number.pdf',
    ],

    'annex' => [
        'phase' => 'Phase :number: :name', 'total' => 'Total', 'free' => 'Free', 'needs' => 'Required from the Second Party',
        'gate' => ':name: :criteria', 'single_payment' => 'Single payment', 'payment' => 'Payment :number',
        'head' => [
            'number' => 'No.', 'item' => 'Item', 'description' => 'Description', 'value' => 'Value (⃁)', 'value_only' => 'Value',
            'phase' => 'Phase', 'time' => 'Duration', 'deliverables' => 'Deliverables', 'approved' => 'Acceptance criteria', 'payment' => 'Payment', 'due' => 'Due',
        ],
    ],

    'summary' => ['amount' => 'Value', 'days' => 'Duration', 'offer' => 'Offer number', 'number' => 'Contract number', 'effective' => 'Effective date'],

    'title' => [
        'details' => 'Entity details for the contract', 'details_sent' => 'Entity details', 'request' => 'Contract request', 'template' => 'Contract drafting',
        'draft' => 'Contract drafting', 'review_client' => 'Review the contract draft', 'review_pm' => 'Review the contract draft',
        'review_ceo' => 'Approve the contract draft', 'review_legal' => 'Notes on the draft', 'read' => 'Contract text',
        'sign' => 'Sign the contract', 'status' => 'Contract track',
    ],

    'tag' => [
        'details' => 'Entity details needed', 'request' => 'Awaiting request', 'drafting' => 'Being drafted', 'pm_review' => 'Project manager review',
        'ceo_approval' => 'Awaiting approval', 'client_review' => 'Draft for review', 'client_sign' => 'Awaiting the client signature',
        'ceo_sign' => 'Awaiting the CEO signature', 'done' => 'In effect', 'preparation' => 'In preparation',
    ],

    'track' => [
        'client' => [
            'offer' => 'Offer approved', 'details' => 'Entity details', 'preparation' => 'Contract preparation',
            'review' => 'Draft review', 'signing' => 'Both parties sign', 'start' => 'Project starts',
        ],
        'staff' => [
            'details' => 'Entity details', 'request' => 'Request', 'drafting' => 'Drafting', 'pm_review' => 'Project manager review',
            'ceo_approval' => 'CEO approval', 'client_review' => 'Client review', 'client_sign' => 'Client signs',
            'ceo_sign' => 'CEO signs', 'done' => 'Archived',
        ],
    ],

    'waiting' => [
        'details' => 'Entity details', 'request' => 'Contract request', 'drafting' => 'Contract drafting', 'pm_review' => 'Project manager review',
        'ceo_approval' => 'CEO approval', 'client_review' => 'Client draft review', 'client_sign' => 'Client signature',
        'ceo_sign' => 'CEO signature', 'done' => 'Contract archived',
    ],

    'task' => [
        'details' => 'Entity details are needed for the contract', 'request' => 'Entity details are ready for the contract request', 'drafting' => 'The contract is waiting to be drafted',
        'pm_review' => 'The contract draft is waiting for review', 'ceo_approval' => 'The contract draft is waiting for approval', 'client_review' => 'The contract draft is ready for review',
        'client_sign' => 'The contract is waiting for signature', 'ceo_sign' => 'The contract is waiting for the CEO signature',
    ],

    'task_action' => [
        'details' => 'Complete the details', 'request' => 'Open the request', 'drafting' => 'Open the draft', 'pm_review' => 'Review the draft',
        'ceo_approval' => 'Open the draft', 'client_review' => 'Review the draft', 'client_sign' => 'Open the signing page', 'ceo_sign' => 'Open the signing page',
    ],

    'next' => [
        'staff' => 'Waiting for: :step. With: :people. Since :date.',
        'nobody' => 'Waiting for: :step since :date.',
        'blocked' => 'No one holds the CEO role now. Signing stops until the system administrator grants it.',
        'kickoff' => 'The contract is complete. Next, set the kickoff meeting date.',
        'kickoff_open' => 'Open the project',
        'done' => 'The contract is complete, and the kickoff date is set.',
        'client' => [
            'details' => 'Next, the project owner completes the entity details.',
            'preparation' => 'Wesal Innovation is preparing the contract draft. You will receive an email when the contract is ready for review.',
            'preparation_member' => 'Wesal Innovation is preparing the contract draft. It will then go to the project owner for review.',
            'client_review' => 'The draft is with the project owner for review.',
            'client_sign' => 'The contract is waiting for the client\'s authorized signatory.',
            'ceo_sign' => 'The client has signed. The contract is waiting for the CEO of Wesal Innovation.',
        ],
    ],

    'send' => [
        'pm_review' => 'Send to the project manager', 'ceo_approval' => 'Send to the CEO', 'client_review' => 'Send to the client',
    ],
    'approve' => [
        'ceo_approval' => 'Approve and send to the CEO', 'client_review' => 'Approve and send to the client',
        'client' => 'Approve the draft', 'and_sign' => 'Approve and continue to signing',
    ],

    'help' => [
        'client' => 'Scroll to read the draft, then approve it. To write a note, select the text in any clause.',
        'staff' => 'Scroll to read the draft, then approve it. To write a note, select the text in any clause.',
        'legal' => 'The text in question is highlighted in the contract. Address each note, then send the updated version.',
    ],

    'log' => [
        'seal_added' => 'Entity seal uploaded', 'seal_replaced' => 'Entity seal replaced', 'seal_removed' => 'Entity seal deleted',
        'details_sent' => 'Entity details sent', 'details_returned' => 'Entity details returned for changes',
        'signing_returned' => 'Contract returned from signing to correct the signatory details', 'draft_created' => 'Draft created, version :version',
        'draft_replaced' => 'Draft created again from the template, version :version', 'party_refreshed' => 'Entity details updated in the draft, version :version',
        'note_done' => 'A note was addressed', 'note_applied' => 'A suggested edit was applied to the text', 'change_requested' => 'Change to entity details requested',
        'requested' => 'Contract requested', 'draft_sent' => 'Draft sent, version :version', 'pm_approved' => 'Draft approved by the project manager',
        'ceo_approved' => 'Draft approved by the CEO', 'ceo_skipped' => 'CEO approval skipped with a written reason',
        'shared' => 'Draft ready for review, version :version', 'pm_notes' => 'Notes from the project manager. Count: :count',
        'ceo_notes' => 'Notes from the CEO. Count: :count', 'client_notes' => 'Notes from the client. Count: :count',
        'client_opened' => 'The contract draft was opened, version :version', 'client_approved' => 'Draft approved by the client, version :version', 'client_signed' => 'Client signed the contract',
        'company_signed' => 'CEO signed, and the contract is in effect', 'manual' => 'A contract signed outside the portal was recorded',
        'manual_undone' => 'The recorded signature was undone, and the contract returned to its previous step',
    ],

    'notice' => [
        'seal_saved' => 'The entity seal was saved.', 'seal_removed' => 'The entity seal was deleted.',
        'saved' => 'Saved. The details can be completed later.', 'details_sent' => 'The details were sent to the project manager.',
        'returned' => 'The details were returned to the client.', 'change' => 'The change request was sent to the project manager.', 'requested' => 'The contract request was sent.', 'started' => 'Contract drafting has started.',
        'created' => 'The draft was created. Review the articles before sending it.', 'part' => 'The article was saved.', 'part_dropped' => 'The article was deleted and the articles after it were renumbered. Check any reference to an article number in the text.', 'sent' => 'The draft was sent.',
        'approved' => 'The draft was approved.', 'client_approved' => 'The draft was approved. Next, the contract is signed.', 'notes' => 'The notes were sent.',
        'signed' => 'The contract was signed.', 'complete' => 'Both parties have signed, and the contract is in effect.', 'template' => 'The template was saved.',
        'party' => 'The entity details were updated in the draft. Review it before sending.',
        'party_restored' => 'The entity details were updated in the draft. The template text replaced an earlier edit in: :parts. Review it before sending.',
        'template_added' => 'The template was added. Review its articles.',
    ],

    'stale' => 'The contract has moved on or a newer version was issued. This is where it stands now.',

    'part_moved' => 'This change was not saved: the article text was changed from another page after it was opened. Refreshing the page shows the new text, and this change can then be restored.',

    'refused' => [
        'party_changed' => 'The entity details changed after the draft was created. Update them in the draft before sending.',
        'party_text' => 'The contract text does not match the recorded entity details, in: :parts. Update the details in the draft. If the details themselves need correcting, return them to the client.',
        'undrawable' => 'Some symbols cannot be written in the contract file, in: :parts. Remove or replace them.',
        'characters' => 'Some symbols cannot be written in the contract file: :characters. Remove or replace them.',
        'undated' => 'The contract date line needs exactly one blank space, where the date of the last signature is written.',
        'empty_clause' => 'An empty clause cannot be saved. Write its text, or delete it with the delete option.',
        'reason' => 'A written reason is needed to complete this step.', 'no_draft' => 'There is no draft yet. Choose a template first.',
        'notes_unsent' => 'Some notes have not been sent. Send or delete them before approving.', 'no_notes' => 'There are no notes to send.',
        'notes_open' => 'Some notes are still open. Address them before sending.',
        'blanks' => 'Some fields are blank in: :parts. Complete them before sending.', 'foreign' => 'There is Arabic text in an English contract, in: :parts.',
        'signatory' => 'The signatory account could not be linked with the registered email. Contact the project manager.',
        'template' => 'There is no template for this choice.', 'part' => 'There is no such article.', 'empty_article' => 'An article needs at least one clause.', 'part_notes' => 'This article has notes that are not handled yet. Handle or close them, then delete the article.', 'last_article' => 'The contract needs at least one article.', 'empty_list' => 'At least one clause must stay in this list.',
        'too_long' => 'The text is longer than the limit of :max characters.', 'segment' => 'The selected text has changed. Select it again.',
        'cannot_apply' => 'This edit cannot be applied automatically. Edit the article, then choose "Mark as done".',
        'foreign_template' => 'There is Arabic text in an English template.',
        'slots' => 'An automatic field such as {{client}} was changed. These fields need to stay as they are.',
    ],

    'code' => ['wrong' => 'The code is wrong or has expired.', 'locked' => 'Too many attempts. Confirmation is paused for 15 minutes.'],

    'invalid' => [
        'seal' => 'The seal image could not be accepted. A PNG image is needed, up to 5 MB and no larger than 1400 × 1400 pixels.',
        'email' => 'Enter a valid email address.', 'signer' => 'This email cannot sign for the entity. Use another email.',
        'phone' => 'Enter a valid mobile number.', 'file' => 'Attach a PDF or an image, up to 20 MB.',
        'characters' => 'Some symbols cannot be written in the contract file. Remove them.',
        'foreign' => 'Write this value in English.',
        'signature' => 'The signature image could not be accepted. A clearer picture of the signature alone on white paper is needed.',
        'strokes' => 'Draw the signature in the space provided.', 'consent' => 'Consent to electronic signature is needed.',
        'date' => 'Enter a valid date.', 'future' => 'The document date cannot be later than today.',
    ],
];
