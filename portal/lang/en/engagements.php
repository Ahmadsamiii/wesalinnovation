<?php

return [
    'show' => require __DIR__.'/engagements/show.php',
    'sign' => require __DIR__.'/engagements/sign.php',
    'ui' => require __DIR__.'/engagements/ui.php',

    'server' => [
        'stale' => 'The contract has moved on or a newer version was issued. This is where it stands now.',

        'refused' => [
            'missing' => 'The contract cannot be sent until these are complete: :list.',
            'characters' => 'Some symbols cannot be written in the contract file: :characters. Remove or replace them.',
            'email_none' => 'The service provider has no email. Return the contract to the project manager to add it.',
            'email_company' => 'The service provider email is a company address. Return the contract to the project manager to correct it.',
            'email_client' => 'The service provider email belongs to a client account. Return the contract to the project manager to correct it.',
            'email_staff' => 'The service provider email belongs to an internal account. Return the contract to the project manager to correct it.',
            'launch_date' => 'The launch date needs to be between the contract start date and today.',
            'extend_date' => 'The new end date needs to be after the current one, and not in the past.',
            'past' => 'The contract period ended before it was signed. Return the contract to the project manager to change the start date.',
            'note' => 'A written reason is needed to complete this step.',
        ],

        'invalid' => [
            'characters' => 'This field has a symbol that cannot be written in the contract file. Remove or replace it.',
            'email' => 'The email address is not valid.',
            'email_company' => 'A company address cannot be used for a service provider. Enter their own email.',
            'email_client' => 'This email belongs to a client account in the portal. Enter another email.',
            'email_staff' => 'This email belongs to an internal account in the portal. Enter another email.',
            'phone' => 'Write the mobile number in digits. It can start with +.',
            'proof' => 'The file needs to be a PDF, or a PNG or JPG image, up to 20 MB.',
            'amount' => 'Write the amount in digits, with up to two decimal places.',
            'date' => 'The date is not valid.',
            'days' => 'Write the delivery period in working days, from 1 to 400.',
            'support_months' => 'Write the operation and support period in months, from 1 to 60.',
            'id_number' => 'The national ID or residence permit number is not correct. Check it against the document itself.',
            'value' => 'The contract value is the total of the payments. To change it after editing the amounts, edit the payment amounts.',
            'long' => 'The text is longer than the limit of :max characters.',
            'rows' => 'There are more lines than the limit of :max.',
        ],

        'fields' => [
            'name' => 'Service provider name', 'entity' => 'Establishment name', 'name_en' => 'Name in English',
            'id_number' => 'National ID or residence permit number', 'registration' => 'Commercial registration number', 'address' => 'Address', 'phone' => 'Mobile number',
            'email' => 'Email', 'rep_name' => 'Name of the establishment representative', 'rep_title' => 'Position of the establishment representative',
            'proof' => 'Legal proof of the right to provide the service',
            'service' => 'Type of service', 'given' => 'What the First Party provides', 'excluded' => 'Outside the services', 'special' => 'Special terms',
            'starts_on' => 'Start date', 'days' => 'Delivery period', 'support_months' => 'Operation and support period', 'support' => 'Operation and technical support after delivery', 'value' => 'Contract value',
            'datakinds' => 'Categories of personal data', 'datasubjects' => 'Data subjects', 'aitools' => 'Approved artificial intelligence tools',
        ],

        'cells' => [
            'services' => ['name' => 'Service', 'about' => 'What it covers'],
            'deliverables' => ['name' => 'Deliverable', 'due' => 'Date', 'criteria' => 'Acceptance criterion'],
            'payments' => ['name' => 'Payment name', 'amount' => 'Amount', 'due' => 'Due date'],
        ],

        'terms' => [
            'review' => 'Time to review a deliverable', 'fix' => 'Time to handle comments', 'pay' => 'Payment time', 'cure' => 'Time to correct a breach',
            'conf' => 'Confidentiality period after the contract ends', 'rate' => 'Delay compensation for each working day', 'cap' => 'Limit of delay compensation',
            'notice' => 'Notice period to end the contract', 'amicable' => 'Time for amicable settlement',
        ],

        'missing' => [
            'none' => [
                'services' => 'At least one service, from the project plan or written',
                'deliverables' => 'At least one deliverable',
                'payments' => 'At least one payment',
            ],
            'row' => [
                'services' => ':field in added service no. :number',
                'deliverables' => ':field in deliverable no. :number',
                'payments' => ':field in payment no. :number',
            ],
            'id_checked' => [
                'person' => 'Confirmation that the valid national ID or residence permit was seen and its number matches',
                'company' => 'Confirmation that the valid commercial registration was seen and its number matches',
            ],
            'past' => 'A new start date, because the contract period with the current one is already over',
            'task' => 'English name and description of task :code in the project plan',
            'project' => 'The project name in its details',
            'manager' => 'The project manager name in the project details',
            'project_en' => 'The English project name in its details',
            'manager_en' => 'The English name of the project manager in the project details',
            'english' => '":field" written in English, the contract language',
            'text' => 'Parts of the contract text that need a review: :parts',
            'email_company' => 'An email that belongs to the service provider, because the current one is a company address',
            'email_client' => 'Another email for the service provider, because the current one belongs to a client account',
            'email_staff' => 'Another email for the service provider, because the current one belongs to an internal account',
        ],

        'text' => [
            'party' => [
                'person' => ':name, national ID or residence permit number :id, address :address, mobile number :phone.',
                'company' => ':name, commercial registration number :id, address :address, mobile number :phone, represented in this Contract by :rep, :rep_title.',
            ],
            'months' => '{1} 1 month|[2,*] :months months',
            'special' => 'Special terms',
            'none' => 'None',
            'provider' => 'Service provider',
            'head' => [
                'services' => ['Service', 'What it covers'],
                'deliverables' => ['Deliverable', 'Date', 'Acceptance criterion'],
                'payments' => ['Payment', 'Amount', 'Due date'],
            ],
            'draft_file' => 'Services contract draft, version :number.pdf',
            'signed_file' => 'Signed services contract :number.pdf',
        ],

        'status' => [
            'draft' => 'Draft', 'returned' => 'Returned for changes', 'legal' => 'Waiting for legal affairs', 'ceo' => 'Waiting for the CEO',
            'blocked' => 'Stopped at the CEO signature', 'person' => 'Waiting for the service provider signature', 'upcoming' => 'Signed and not started yet',
            'active' => 'In effect', 'finished' => 'Period ended', 'ended' => 'Ended early', 'cancelled' => 'Cancelled',
        ],

        'waiting' => [
            'draft' => 'Contract preparation by the project manager', 'legal' => 'Legal affairs approval', 'ceo' => 'CEO approval and signature',
            'person' => 'Service provider signature', 'done' => 'Signing complete', 'cancelled' => 'Contract cancelled',
        ],

        'track' => [
            'draft' => 'Contract preparation', 'legal' => 'Legal affairs', 'ceo' => 'CEO approval and signature', 'person' => 'Service provider signature', 'done' => 'Contract in effect',
        ],

        'task' => [
            'draft' => 'A services contract draft has not been sent yet', 'returned' => 'A services contract was returned with a note', 'legal' => 'A services contract is waiting for legal affairs approval',
            'ceo' => 'A services contract is waiting for the CEO approval and signature', 'person' => 'The services contract is waiting for signature',
        ],

        'task_action' => ['draft' => 'Complete the draft', 'returned' => 'Open the note', 'legal' => 'Review the contract', 'ceo' => 'Open the contract', 'person' => 'Open the contract'],

        'log' => [
            'created' => 'Contract draft created',
            'sent' => 'Contract sent, version :version',
            'legal_skipped' => 'Legal affairs step skipped, because no one holds this role now',
            'legal_approved' => 'Contract approved by legal affairs, version :version',
            'legal_returned' => 'Contract returned by legal affairs with a note',
            'ceo_signed' => 'Contract approved and signed by the CEO, version :version',
            'ceo_returned' => 'Contract returned by the CEO with a note',
            'person_returned' => 'Contract returned by the service provider with a note',
            'person_signed' => 'Service provider signed, and the contract is in effect',
            'launched' => 'Launch date recorded',
            'extended' => 'End date moved to :to',
            'ended' => 'Contract ended',
            'cancelled' => 'Contract cancelled',
        ],

        'roles' => [
            'pm' => 'Project manager', 'legal' => 'Legal affairs', 'ceo' => 'Chief Executive Officer', 'admin' => 'System administrator', 'person' => 'Service provider',
        ],

        'facts' => [
            'number' => 'Contract no.', 'project' => 'Project', 'provider' => 'Service provider', 'service' => 'Service', 'amount' => 'Contract value',
            'effective' => 'In effect from', 'starts_on' => 'Start date', 'days' => 'Delivery period', 'support_months' => 'Operation and support period',
            'launched_on' => 'Launch date', 'expected_end' => 'Expected end', 'ends_on' => 'End date', 'note' => 'Note',
            'returned_on' => 'Returned on', 'username' => 'Username', 'manager' => 'Project manager', 'manager_phone' => 'Project manager mobile',
            'step' => 'Current step', 'waiting_on' => 'Waiting on',
        ],

        'defaults' => [
            'service' => 'Software development',
            'given' => [
                'The approved requirements, designs and matrix of roles and permissions.',
                'The project repository, the test and production environments and the domain, with the access they require.',
                'Integration details for other systems and their technical documents.',
            ],
            'excluded' => [
                'delivery' => [
                    'Visual identity design, and writing and entering content.',
                    'Fees for hosting, domains, licenses and text messages, and operation and technical support after the Contract ends.',
                ],
                'support' => [
                    'Visual identity design, and writing and entering content.',
                    'Fees for hosting, domains, licenses and text messages.',
                ],
            ],
            'deliverables' => [
                [
                    'name' => 'System structure: database schema, permission design and integration plan',
                    'criteria' => 'Covers all the services in Annex (1) and matches the approved matrix of roles and permissions',
                ],
                [
                    'name' => 'All services with integration on the test environment',
                    'criteria' => 'The approved functions work without an error that stops their use, each role works within its permissions, and the screens match the approved designs',
                ],
                [
                    'name' => 'Test results and publishing on the approved domain',
                    'criteria' => 'The Project passes the performance, security and compatibility tests, with no error that stops a service and no high risk security vulnerability',
                ],
                [
                    'name' => 'Source code, development guide and component list',
                    'criteria' => 'The system can be built from the repository by following the guide alone, and the list in Annex (5) is complete',
                ],
                [
                    'name' => 'Operation and support reports every 3 months',
                    'due' => 'The end of every 3 months from the Launch Date',
                    'criteria' => 'Shows the reported faults, what was handled and how long it took, the security updates, and the result of a test to restore a backup',
                ],
            ],
            'due_day' => 'Day :day',
            'delivery_payments' => [
                ['name' => 'First', 'due' => 'After acceptance of deliverable 1'],
                ['name' => 'Second', 'due' => 'After acceptance of deliverable 2'],
                ['name' => 'Third', 'due' => 'After acceptance of deliverables 3 and 4'],
            ],
            'first_payment' => ['name' => 'First: delivery', 'due' => 'After acceptance of deliverables 1 to 4'],
            'support_payment' => ['name' => ':payment: operation and support', 'due' => 'After acceptance of the :quarter three month report'],
            'ordinals' => [
                'First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth', 'Seventh', 'Eighth', 'Ninth', 'Tenth', 'Eleventh', 'Twelfth', 'Thirteenth', 'Fourteenth',
                'Fifteenth', 'Sixteenth', 'Seventeenth', 'Eighteenth', 'Nineteenth', 'Twentieth', 'Twenty first',
            ],
            'datakinds' => 'Account and contact data of project users, and the data entered in its services',
            'datasubjects' => 'Project users and people who work for the Client',
            'aitools' => 'None',
        ],
    ],
];
