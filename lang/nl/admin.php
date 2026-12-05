<?php

declare(strict_types=1);

/*
 * The panel's own sentences: inviting a colleague and choosing a password.
 *
 * A key exists here or it exists nowhere - an admin may override a value, never invent
 * a key (ADR-0005). lang/en/admin.php must stay in sync; a test holds the two together.
 */

return [
    'title' => 'Beheerders',
    'invite' => 'Nieuwe beheerder',
    'since' => 'Beheerder sinds',
    'invite_name' => 'Naam',
    'invite_email' => 'E-mailadres',
    'invite_submit' => 'Uitnodiging versturen',
    'invite_sent' => 'De uitnodiging is verstuurd.',
    'exists' => 'Deze beheerder bestaat al.',
    'invitation' => [
        'subject' => 'Uitnodiging voor het beheer van :brand',
        'salutation' => 'Hallo :name,',
        'intro' => 'Je bent uitgenodigd om :brand te beheren. Kies een wachtwoord en je kunt meteen inloggen.',
        'cta' => 'Wachtwoord kiezen',
        'expires' => 'Deze link werkt tot :moment. Daarna kun je een nieuwe aanvragen.',
        'ignore' => 'Heb je dit niet verwacht? Dan hoef je niets te doen: je kunt deze mail negeren.',
        'signature' => 'Groeten, :brand',
        'footer' => 'Deze mail is verstuurd door :brand (:host).',
    ],
    'set' => [
        'title' => 'Wachtwoord kiezen',
        'explain' => 'Kies een wachtwoord van minimaal 12 tekens. Daarna kun je inloggen.',
        'password' => 'Wachtwoord',
        'confirmation' => 'Nog een keer',
        'submit' => 'Wachtwoord opslaan',
        'signed_in' => 'Je account is aangemaakt. Stel daarna je 2FA in.',
        'done' => 'Je wachtwoord is opgeslagen. Je kunt nu inloggen.',
        'used' => 'Deze link is al gebruikt of verlopen. Vraag een nieuwe aan.',
    ],
    'reset' => [
        'subject' => 'Wachtwoord herstellen voor :brand',
        'salutation' => 'Hallo :name,',
        'intro' => 'Je vroeg een nieuw wachtwoord voor :brand. Via de knop hieronder kies je er een.',
        'cta' => 'Nieuw wachtwoord kiezen',
        'expires' => 'Deze link werkt tot :moment. Daarna vraag je gewoon een nieuwe aan.',
        'ignore' => 'Heb je dit niet aangevraagd? Dan hoef je niets te doen: je wachtwoord blijft zoals het was.',
        'signature' => 'Groeten, :brand',
        'footer' => 'Deze mail is verstuurd door :brand (:host).',
        'title' => 'Wachtwoord vergeten',
        'explain' => 'Vul je e-mailadres in. Als het bij ons bekend is, sturen we je een link om een nieuw wachtwoord te kiezen.',
        'email' => 'E-mailadres',
        'submit' => 'Stuur mij een link',
        'sent' => 'Als dit adres bij ons bekend is, is er een mail verstuurd.',
        'choose' => 'Nieuw wachtwoord kiezen',
        'done' => 'Je wachtwoord is gewijzigd. Andere apparaten zijn uitgelogd; log in met je nieuwe wachtwoord.',
        'problem' => 'Deze link is verlopen of al gebruikt. Vraag hieronder een nieuwe aan.',
    ],
];
