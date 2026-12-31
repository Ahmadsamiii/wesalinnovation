<?php

return [
    'title' => 'Document verification',
    'missing' => 'No document has this code',
    'missing_about' => 'Check the code on the document, or ask Wesal Innovation for a new copy.',
    'kind' => ['contract' => 'Project contract', 'engagement' => 'Services contract'],
    'state' => ['signed' => 'Signed document', 'draft' => 'Draft', 'ended' => 'Ended contract', 'cancelled' => 'Cancelled contract'],
    'about' => [
        'signed' => 'This document is recorded in the Wesal Innovation portal, and both parties have signed it.',
        'outside' => 'This contract was signed outside the portal and recorded in it, so no signed copy is kept here.',
        'draft' => 'This is a draft that the parties have not signed yet, so it is not a binding contract.',
        'ended' => 'This contract has ended, and it stays on record under its number.',
        'cancelled' => 'This contract was cancelled, so it is not in force.',
        'copy' => 'This file is a draft. The contract itself was signed under number :number.',
    ],
    'fact' => [
        'kind' => 'Document type',
        'number' => 'Document number',
        'date' => 'Signing date',
        'registered' => 'Registration date',
        'code' => 'Verification code',
        'fingerprint' => 'Signed file fingerprint',
    ],
    'fingerprint_about' => 'Compare this fingerprint with the one for your file to confirm it has not changed.',
];
