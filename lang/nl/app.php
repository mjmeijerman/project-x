<?php

declare(strict_types=1);

/*
 * The shipped Dutch copy for this instance. The admin may override a value; it may
 * never add a key (ADR-0005). Every key here exists in lang/en/app.php too, and a
 * test keeps the two files in sync.
 */
return [
    'tagline' => 'Trainings- en certificeringsplatform voor de zorg.',
    // The stranger reads this first: what the product does for them, not how it is built.
    'intro' => 'Volg de lessen in je eigen tempo, maak de eindtoets en haal je certificaat. Alles op één plek, in het Nederlands en in het Engels.',
    // The front door: two doors, the courses on offer, and how it works.
    'door_courses' => 'Naar mijn cursussen',
    'door_login' => 'Inloggen',
    'courses_title' => 'Cursussen op deze omgeving',
    'courses_empty' => 'Er staan nog geen cursussen open. Een uitnodiging per mail is de manier om te beginnen.',
    'steps_title' => 'Zo werkt het',
    'steps.invitation' => 'Je ontvangt een uitnodiging per mail en kiest een wachtwoord.',
    'steps.learn' => 'Je volgt de lessen in je eigen tempo; je voortgang wordt bewaard.',
    'steps.certificate' => 'Je rondt de cursus af en je certificaat staat klaar: met een nummer, en geldig tot een datum.',
    'staff' => 'Beheer',
    'admin' => 'Beheer',
    'health' => 'Status van de omgeving',
    // The two switches in the shell: a visitor's language and light/dark choice.
    'language' => 'Taal',
    'appearance' => 'Weergave',
    // The name of each shipped language, spoken by the language switch: "NL" is a code
    // on a button, and a screen reader reads two letters unless the button says the
    // name. Nested under `language`, so the key stays in the appearance group.
    'language_code' => [
        'nl' => 'Nederlands',
        'en' => 'Engels',
    ],
    'light' => 'licht',
    'dark' => 'donker',
    // The third state of the switch: the visitor's own operating system decides.
    'system' => 'systeem',

    'password_show' => 'Wachtwoord tonen',
    'password_hide' => 'Wachtwoord verbergen',
];
