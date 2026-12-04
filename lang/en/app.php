<?php

declare(strict_types=1);

/*
 * The shipped English copy. Same keys as lang/nl/app.php: the files decide which
 * keys exist, an override only changes a value.
 */
return [
    'tagline' => 'Training and certification platform for healthcare.',
    'intro' => 'Work through the lessons at your own pace, take the final exam and earn your certificate. All in one place, in Dutch and in English.',
    // The front door: two doors, the courses on offer, and how it works.
    'door_courses' => 'Go to my courses',
    'door_login' => 'Sign in',
    'courses_title' => 'Courses on this instance',
    'courses_empty' => 'No course is open yet. An invitation by mail is how you start.',
    'steps_title' => 'How it works',
    'steps.invitation' => 'You receive an invitation by mail and choose a password.',
    'steps.learn' => 'You work through the lessons at your own pace; your progress is kept.',
    'steps.certificate' => 'You finish the course and your certificate is ready: it carries a number, and is valid until a date.',
    'staff' => 'Admin',
    'admin' => 'Admin',
    'health' => 'Instance status',
    // The two switches in the shell: a visitor's language and light/dark choice.
    'language' => 'Language',
    'appearance' => 'Appearance',
    // The name of each shipped language, spoken by the language switch: "EN" is a code
    // on a button, and a screen reader reads two letters unless the button says the
    // name. Nested under `language`, so the key stays in the appearance group.
    'language_code' => [
        'nl' => 'Dutch',
        'en' => 'English',
    ],
    'light' => 'light',
    'dark' => 'dark',
    // The third state of the switch: the visitor's own operating system decides.
    'system' => 'system',

    'password_show' => 'Show password',
    'password_hide' => 'Hide password',
];
