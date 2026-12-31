<?php

return [
    'lines' => [
        'before' => [
            'The due date of :duty is approaching.',
            'The due date recorded in Wesal is <b>:due</b>, which is <b>:left</b>. <b>Complete the duty</b> and save its proof in Wesal before then.',
        ],
        'last' => [
            'The due date of :duty is in its final days.',
            'The due date recorded in Wesal is <b>:due</b>, which is <b>:left</b>. <b>Complete the duty</b> and save its proof in Wesal.',
        ],
        'late' => [
            'The due date of :duty has passed.',
            'The due date recorded in Wesal was <b>:due</b>, which is <b>:left</b>, and its completion has not been recorded. If it was done, <b>record it with its proof</b>. If not, <b>complete it now</b> or tell the specialist what is blocking it.',
        ],
        'late_ceo' => [
            'The completion of :duty is late.',
            'The due date recorded in Wesal was <b>:due</b>, and its completion has not been recorded. The owner is <b>:duty_owner</b>. This is for your information, so you can follow up with them if needed.',
        ],
    ],
    'fact' => ['authority' => 'Authority', 'due' => 'Due date', 'owner' => 'Owner'],
    'action' => 'Open the duty',
    'review' => 'The date is recorded in the Wesal settings and is reviewed by a specialist.',
];
