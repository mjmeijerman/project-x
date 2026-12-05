<?php

declare(strict_types=1);

return [
    'title' => 'Certificates',
    'holder' => 'Participant',
    'course' => 'Course',
    'issued' => 'Issued',
    'number' => 'Certificate number',
    'revoke' => 'Revoke',
    'reason' => 'Reason',
    'revoked' => 'Revoked',
    'revoked_on' => 'This certificate was revoked on :date and is no longer valid.',
    'check' => 'This page belongs to certificate number :number. If that number does not match the certificate you were shown, the certificate is not valid.',

    // The sample on the front door: a reference that is not in the register.
    'sample' => [
        'title' => 'This is what a certificate looks like',
        'badge' => 'Sample',
        'holder' => 'A learner',
        'course' => 'Example course',
        'issued' => '1 January 2026',
        'number' => 'CERT-2026-EXAMPLE',
        'note' => 'A real certificate carries the learner\'s name, the course, the date and a number anyone can verify.',
    ],
];
