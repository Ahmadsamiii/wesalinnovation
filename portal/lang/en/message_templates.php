<?php

return [
    'systems' => ['account' => 'Account and sign-in', 'legal' => 'Contracts and legal affairs', 'projects' => 'Projects and meetings'],

    'general' => ['General template', 'Used in every email.'],

    'account' => [
        'code' => ['Sign-in verification code', 'When signing in to the portal.'],
        'reset' => ['Password recovery', 'When a new password is requested.'],
        'invite_staff' => ['Employee invitation', 'When a new employee account is added.'],
        'invite_ceo' => ['CEO invitation', 'When an account is added for the person given the CEO role.'],
        'invite_client' => ['Client invitation', 'When a new client account is added.'],
    ],

    'contract' => [
        'data' => ['Client details needed', 'After the offer is approved and the account is activated.'],
        'returned' => ['Client details returned for changes', 'When the project manager returns the details with a note.'],
        'change_requested' => ['Request to change contract details', 'When the client asks to change its details.'],
        'request' => ['Client details received', 'After the client sends its details.'],
        'drafting' => ['Contract request waiting to be drafted', 'After the project manager requests the contract.'],
        'notes' => ['Notes on the contract draft', 'When notes are sent on the draft.'],
        'pm_review' => ['Contract draft awaiting review', 'After legal affairs sends the draft.'],
        'ceo_approval' => ['Contract draft awaiting approval', 'After the project manager reviews the draft.'],
        'draft' => ['Contract draft ready for review', 'After the CEO approves the draft.'],
        'approved' => ['Contract draft approved', 'After the client approves the draft.'],
        'sign_code' => ['Contract signing code', 'When confirming a signature.'],
        'sign' => ['Contract awaiting the client signature', 'After the client approves the draft.'],
        'ceo_sign' => ['Contract awaiting the CEO signature', 'After the client signs.'],
        'vacant' => ['Contract stopped, no CEO', 'When the contract reaches the CEO signature and no one holds the role.'],
        'nobody' => ['Contract stopped, no recipient', 'When no client account can complete the current step.'],
        'signed' => ['Contract fully signed', 'After both parties sign.'],
        'r_details' => ['Reminder for client details', 'When the client details are late.'],
        'r_activate_1' => ['First reminder to activate the account', 'When the project owner has not activated the account.'],
        'r_activate_2' => ['Second reminder to activate the account', 'After the first reminder, with no activation.'],
        'r_activate_3' => ['Final reminder to activate the account', 'After the second reminder, with no activation.'],
        'r_request' => ['Reminder to request the contract', 'When the contract request is late after the client details arrive.'],
        'r_drafting' => ['Reminder to draft the contract', 'When drafting is late.'],
        'r_pm_review' => ['Reminder to review the contract draft', 'When the review is late.'],
        'r_ceo_approval' => ['Reminder to approve the contract draft', 'When the approval is late.'],
        'r_client_review' => ['Reminder to read the contract draft', 'When the client has not replied to the draft.'],
        'r_client_sign' => ['Client reminder to sign the contract', 'When the client signature is late.'],
        'r_ceo_sign' => ['CEO reminder to sign the contract', 'When the CEO signature is late.'],
        'late' => ['Delayed contract', 'After three reminders with no progress.'],
    ],

    'contracts' => [
        'many' => ['Reminder for several contracts', 'When more than one contract waits for the same person.'],
        'late' => ['Delayed contracts', 'When more than one contract is late with someone else.'],
        'mixed' => ['Contracts that need follow-up', 'When some contracts wait for the recipient and others are late with someone else.'],
        'assigned' => ['Open contracts moved', 'When a role with open contracts is granted.'],
    ],

    'owner' => [
        'activation' => ['Project approved, with account activation', 'After the offer is approved, when the account is not active.'],
        'approved' => ['Project approved', 'After the offer is approved, when the account is active.'],
    ],

    'approval' => [
        'approved' => ['Offer approved', 'When the client approves the offer.'],
        'second' => ['Second approval of the same offer', 'When an approved offer is approved again.'],
        'mail_failed' => ['Owner email failed', 'After every attempt to email the owner fails.'],
        'company_email' => ['Approval from a company address', 'When the approval comes from a company address with no account.'],
        'suspended_account' => ['Approval from a stopped account', 'When the approval comes from a stopped account.'],
    ],

    'project' => [
        'added' => ['Invitation to view a project', 'When an active account is added to the project.'],
        'phase_started' => ['New phase started', 'After the previous phase is approved.'],
        'deliverable' => ['New deliverable to review', 'When a deliverable is uploaded for the client.'],
        'gate_opened' => ['New approval point', 'When an approval point opens for the client.'],
        'gate_reminder' => ['Reminder of the reply deadline', 'One working day before the reply time ends.'],
        'gate_last' => ['Last day to reply', 'On the last day to reply to an approval point.'],
        'gate_approved' => ['Point approved', 'When the client approves a point.'],
        'gate_changes' => ['Changes requested on a point', 'When the client asks for changes.'],
        'gate_implicit' => ['Approved when time ran out', 'When the reply time ends without a reply.'],
        'comment' => ['New comment', 'When a comment is added to a deliverable or task.'],
        'need_done' => ['Client item complete', 'When the client completes a requested item.'],
        'invoice' => ['Invoice issued', 'When an invoice is uploaded for the client.'],
    ],

    'meeting' => [
        'guest_booked' => ['Meeting confirmed, to the client', 'When a meeting is booked.'],
        'guest_moved' => ['Meeting rescheduled, to the client', 'When another time is chosen.'],
        'guest_cancelled' => ['Meeting cancelled, to the client', 'When the meeting is cancelled.'],
        'manager_booked' => ['Meeting confirmed, to the project manager', 'When the client books a meeting.'],
        'manager_moved' => ['Meeting rescheduled, to the project manager', 'When the client chooses another time.'],
        'manager_cancelled' => ['Meeting cancelled, to the project manager', 'When someone else cancels the meeting.'],
    ],

    'to' => [
        'holder' => 'Account holder', 'owner' => 'Project owner', 'signatory' => 'Authorized signatory', 'guest' => 'Client representative', 'signer' => 'Person signing the contract',
        'parties' => 'Contract parties', 'members' => 'New project member', 'both' => 'Project owner or manager', 'manager' => 'Project manager', 'ceo' => 'CEO',
        'admin' => 'System administrator', 'lawyer' => 'Lawyer', 'step' => 'Person the contract waits for', 'successor' => 'New role holder',
    ],

    'vars' => [
        'project' => 'project name', 'entity' => 'client name', 'as' => 'CEO capacity', 'value' => 'contract value', 'days' => 'delivery time', 'summary' => 'project summary',
        'manager' => 'project manager name', 'manager_phone' => 'project manager mobile', 'version' => 'draft number', 'note' => 'note', 'notes' => 'number of notes',
        'requested_on' => 'request date', 'pm_note' => 'project manager note', 'signatory' => 'signatory name', 'approved_version' => 'approved version number',
        'approved_by' => 'approver name', 'approved_at' => 'approval time', 'username' => 'username', 'signed_for_client' => 'client signer name',
        'client_signed_on' => 'client signing date', 'number' => 'contract number', 'effective' => 'effective date', 'sent_on' => 'sending date', 'step' => 'current step',
        'waiting_on' => 'person awaited', 'entity_data' => 'client details needed', 'signatory_data' => 'signatory details needed', 'attachment_data' => 'attachment needed',
        'count' => 'number of contracts', 'item' => 'item name', 'ref' => 'approval number', 'approved_on' => 'approval date', 'total' => 'project value', 'duration' => 'delivery time',
        'system' => 'system link', 'role' => 'role', 'approver' => 'approver name', 'email' => 'email address', 'phone' => 'mobile number',
        'day' => 'meeting day', 'time' => 'meeting time', 'length' => 'meeting length', 'organisation' => 'client name', 'contact' => 'client representative name',
        'minutes' => 'minutes valid', 'hours' => 'hours valid', 'name' => 'title and name', 'year' => 'year', 'code' => 'code', 'link' => 'link',
    ],

    'fields' => [
        'text' => 'Text', 'heading' => 'Heading', 'foot' => 'Last line',
        'subject' => 'Subject', 'title' => 'Text', 'lines' => 'Text', 'after' => 'Text after the details', 'facts' => 'Message details', 'action' => 'Button text',
        'hint' => 'Note under the button', 'note' => 'Note below the message', 'place' => 'Second line', 'cc' => 'Cc', 'bcc' => 'Bcc',
        'salam' => 'First line', 'morning' => 'Employees, morning', 'afternoon' => 'Employees, afternoon', 'evening' => 'Employees, evening', 'formal' => 'Clients',
        'honorific' => 'Show the chosen title before the name', 'press' => 'Above the button', 'press_x' => 'Before a form is chosen', 'link_hint' => 'Above the link',
        'signoff' => 'Thank-you line', 'signer' => 'Signature', 'rights' => 'Rights line', 'sender' => 'Sender name', 'copy' => 'Copy every message to',
        'link_web' => 'Website', 'link_phone' => 'Phone', 'link_whatsapp' => 'WhatsApp', 'link_mail' => 'Email', 'link_x' => 'X', 'link_instagram' => 'Instagram', 'link_linkedin' => 'LinkedIn',
    ],

    'every' => 'All messages',
    'variants' => ['ar-m' => 'Arabic, male', 'ar-f' => 'Arabic, female', 'en-m' => 'English, male', 'en-f' => 'English, female', 'all' => 'All versions'],
    'actions' => ['publish' => 'Published', 'restore' => 'Original restored', 'revert' => 'Previous text restored', 'stop' => 'Sending stopped', 'start' => 'Sending turned on'],

    'samples' => [
        'client' => ['m' => 'Abdullah Mazen', 'f' => 'Nouf Mazen'], 'staff' => ['m' => 'Salem Rashed', 'f' => 'Reem Adel'], 'manager' => 'Badr Saleh',
        'project' => 'Initiatives Platform', 'entity' => 'Initiatives Association', 'item' => 'Project plan', 'note' => 'A valid authorization letter needs to be attached.',
        'summary' => 'Digital platform development. Phases: analysis, design and development.', 'signatory' => 'Abdullah Mazen, General Manager', 'step' => 'Contract signature',
        'licence' => 'Licence number and national address', 'person' => 'Name, title, email and mobile', 'attachment' => 'Signing authorization letter',
        'role' => ['m' => 'Project owner', 'f' => 'Project owner'],
    ],

    'brand' => 'Wesal Innovation',

    'errors' => [
        'check' => 'Publishing is blocked until the marked fields are fixed.',
        'required' => 'This field is required.',
        'long' => 'The text is too long. The limit is :max characters.',
        'many_lines' => 'There are too many lines. The limit is :max.',
        'one_line' => 'This field takes one line.',
        'unknown' => '{:name} is not a known variable. The available variables are below the text.',
        'braces' => 'Write each variable between an opening and a closing brace {}.',
        'misplaced' => '{:name} cannot be used in this field.',
        'missing' => 'The text needs to mention {:name}.',
        'html' => 'HTML code is not accepted. A word between two asterisks arrives in bold.',
        'arabic' => 'The English version cannot contain Arabic letters.',
        'fact' => 'This detail is not available for this message.',
        'plain' => 'The name of a detail is written without the symbols {} and *.',
        'fact_twice' => 'This detail is repeated.',
        'emails' => 'Enter valid email addresses separated by commas. The limit is :max.',
        'email' => 'Enter a valid email address.',
        'link' => 'Enter a valid link that starts with https.',
        'phone' => 'Enter a valid number with the country code, such as +966500000000.',
        'conflict' => 'Another change to this message was published while you were working. The published text now appears, and your draft is kept for review before you publish it.',
        'locked' => 'This message is always sent, because it is needed for sign-in or account security.',
    ],
];
