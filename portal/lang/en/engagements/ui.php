<?php

return [
    'team' => [
        'title' => 'Service provider contracts',
        'about' => 'The project opens to a service provider once both parties have signed, and only for the term of the contract.',
        'new' => 'New services contract',
        'none' => 'This project has no services contracts yet.',
        'none_about' => 'The contract form is filled with services from the project plan and suggested terms. The service provider details, the start date and the contract value remain to be entered.',
    ],

    'index' => [
        'about' => 'Services contracts across all projects',
        'none' => 'No services contracts yet.',
    ],

    'card' => [
        'undated' => 'The term is not set yet',
        'starts' => 'The term starts on :start',
        'expected' => 'From :start, expected to end on :end',
        'period' => 'From :start to :end',
        'with' => 'With :people since :date',
    ],

    'form' => [
        'edit_title' => 'Edit contract: :name',
        'about' => 'The suggested texts and periods can be edited. The draft can be saved incomplete and finished later.',
        'returned' => 'The contract was returned for changes. The note:',
        'missing' => 'Needed before sending',
        'complete' => 'The contract details are complete. It is sent from the preview page.',

        'provider' => '1. Service provider',
        'services' => '2. Services',
        'deliverables' => '3. Deliverables and payments',
        'terms' => '4. Period and terms',

        'party' => 'Type of service provider',
        'parties' => ['person' => 'Individual', 'company' => 'Establishment'],
        'name_hint' => 'As in the official document',
        'name_en_hint' => 'Required when the contract is in English',
        'address_hint' => 'City, district, street and building number',
        'email_hint' => 'The contract is sent here for signing, and the account uses it',
        'id_checked' => [
            'person' => 'I have seen the valid ID or residence permit and matched its number.',
            'company' => 'I have seen the valid commercial registration and matched its number.',
        ],
        'proof_hint' => 'A commercial registration, a written approval from the employer or a work permit. Do not upload a copy of the ID or residence permit.',
        'proof_choose' => 'Choose a PDF file or an image',
        'proof_replace' => 'Replace the file',
        'proof_kept' => 'Saved file:',
        'proof_again' => 'The chosen file was not saved because another field has an error. Choose it again.',

        'tasks' => 'From the project plan',
        'tasks_about' => 'Only the name and description of the service go into the contract. Project amounts do not.',
        'tasks_none' => 'The project plan has no tasks. Write the services below.',
        'chosen' => ':on of :total',
        'choose_all' => 'Select all',
        'choose_none' => 'Clear selection',
        'extra' => 'Other services',
        'extra_about' => 'What the project plan does not include',
        'line_hint' => 'One item per line',
        'special_hint' => 'Optional, one term per line',

        'outputs' => 'Deliverables',
        'outputs_about' => 'Each deliverable is reviewed against its acceptance criterion.',
        'payments' => 'Payments',
        'payments_about' => 'Each payment falls due as written next to it.',
        'value_hint' => 'Split across the payments at :shares. Each amount can be edited.',
        'comma' => ', ',
        'and' => ' and ',
        'value_custom' => 'The amounts were edited, so the value is their total. To change it, edit the payment amounts.',
        'total' => 'Total',

        'row' => ['services' => 'Service', 'deliverables' => 'Deliverable', 'payments' => 'Payment'],
        'add' => ['services' => 'Add a service', 'deliverables' => 'Add a deliverable', 'payments' => 'Add a payment'],
        'remove' => 'Delete',

        'support' => 'Does the contract include operation and technical support after delivery?',
        'answers' => ['no' => 'No, delivery only', 'yes' => 'Yes'],
        'renewed' => 'The suggested services, deliverables, payments and terms were updated to match.',
        'untouched' => 'The suggested services and terms were updated. The deliverables or payments were edited earlier, so they need a review.',
        'days_hint' => 'In working days',
        'months_hint' => 'In months, from the launch date',
        'locale_hint' => 'The suggested texts follow the contract language. Edited texts stay as written.',
        'periods' => 'Periods and compensation',
        'periods_about' => 'Suggested values, edited when needed',
        'privacy' => 'Personal data and AI tools',
        'privacy_about' => 'The data the service provider can see and the tools allowed',

        'unsaved' => 'Unsaved changes',
        'leave_about' => 'What was written after the last save of the draft is lost when leaving the page.',
        'save' => 'Save draft',
        'preview' => 'Save and preview the contract',
    ],

    'notice' => [
        'saved' => 'The draft was saved.',
        'sent' => [
            'legal' => 'The contract was sent to Legal Affairs.',
            'ceo' => 'The contract was sent to the CEO.',
        ],
        'cancelled' => 'The contract was cancelled.',
        'ended' => 'The contract was ended.',
        'launched' => 'The launch date was saved, and the end date is now set.',
        'extended' => 'The end date was moved, and the new date was sent to the service provider.',
    ],
];
