<?php

declare(strict_types=1);

/*
 * The shipped Dutch copy for this instance. The admin may override a value; it may
 * never add a key (ADR-0005). Every key here exists in lang/en/app.php too, and a
 * test keeps the two files in sync.
 */
return [
    'tagline' => 'Trainings- en certificeringsplatform voor de zorg.',
    'intro' => 'De drie bounded contexts (Catalog, Enrollment, Certification) staan klaar en de kwaliteitspoort is groen.',
    'admin' => 'Beheer',
    'health' => 'health check',
    // The two switches in the shell: a visitor's language and light/dark choice.
    'language' => 'Taal',
    'appearance' => 'Weergave',
    'light' => 'licht',
    'dark' => 'donker',
    // The third state of the switch: the visitor's own operating system decides.
    'system' => 'systeem',
];
