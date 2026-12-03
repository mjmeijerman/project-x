<?php

declare(strict_types=1);

/*
 * Everything a trainee reads: the invitation mail, the page behind the link, the
 * sign-in form and the learner shell. Dutch and English carry the same keys - a test
 * keeps the two files on one set, because a missing key is a bug and not a fallback.
 */

return [
    'title' => 'Deelnemers',

    'invitation' => [
        'subject' => 'Uitnodiging voor :brand',
        'salutation' => 'Hallo :name,',
        'intro' => ':brand heeft een account voor je klaargezet. Je hoeft alleen nog een wachtwoord te kiezen.',
        'cta' => 'Wachtwoord kiezen',
        'expires' => 'Deze link werkt tot :moment. Daarna vraag je gewoon een nieuwe aan.',
        'ignore' => 'Had je dit niet verwacht? Dan hoef je niets te doen en kun je deze mail weggooien.',
        'signature' => 'Groeten, :brand',
        'chosen' => 'Je wachtwoord is ingesteld. Log in om verder te gaan.',
        'resent' => 'Als dit adres bij ons bekend is, is er een nieuwe uitnodiging onderweg.',
        'title' => 'Kies je wachtwoord',
        'explain' => 'Welkom, :name. Kies een wachtwoord van minstens 12 tekens.',
        'password' => 'Wachtwoord',
        'confirmation' => 'Nog een keer',
        'submit' => 'Account aanmaken',
        'resend' => 'Stuur mij een nieuwe link',
        'email' => 'Je e-mailadres',
        'problem' => [
            'title' => 'Deze link werkt niet meer',
            'expired' => 'Deze uitnodiging is verlopen. Vraag hieronder een nieuwe link aan.',
            'used' => 'Deze uitnodiging is al gebruikt. Log in met het wachtwoord dat je hebt gekozen, of vraag een nieuwe link aan.',
        ],
    ],

    'login' => [
        'title' => 'Inloggen',
        'explain' => 'Log in met het e-mailadres waarop je de uitnodiging hebt ontvangen.',
        'email' => 'E-mailadres',
        'password' => 'Wachtwoord',
        'submit' => 'Inloggen',
        'failed' => 'Deze combinatie van e-mailadres en wachtwoord klopt niet.',
        'throttle' => 'Te veel pogingen. Probeer het over :seconds seconden opnieuw.',
        'logout' => 'Uitloggen',
        'no_account' => 'Nog geen account? Een uitnodiging komt per mail van je opleider.',
    ],

    'shell' => [
        'courses' => 'Mijn cursussen',
        'certificates' => 'Mijn certificaten',
        'language' => 'Taal',
        'mode' => 'Weergave',
        'light' => 'Licht',
        'dark' => 'Donker',
        'greeting' => 'Hallo :name',
    ],

    'courses' => [
        'title' => 'Mijn cursussen',
        'empty' => 'Je hebt nog geen cursus. Zodra je een uitnodiging accepteert, staat je cursus hier.',
        'progress' => ':done van :total lessen',
        'open' => 'Openen',
        'back' => 'Terug naar mijn cursussen',
        'lessons' => 'Lessen',
        'mark_done' => 'Markeer als gedaan',
        'done' => 'Gedaan',
        'completed' => 'Deze cursus is afgerond.',
        'cancelled' => 'Deze cursus is niet meer beschikbaar.',
    ],

    'certificates' => [
        'title' => 'Mijn certificaten',
        'empty' => 'Je hebt nog geen certificaat. Rond een cursus af en het verschijnt hier.',
        'number' => 'Nummer',
        'course' => 'Cursus',
        'issued' => 'Afgegeven',
        'revoked' => 'Ingetrokken',
        'check' => 'Openen',
    ],
];
