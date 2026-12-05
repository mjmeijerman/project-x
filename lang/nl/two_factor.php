<?php

declare(strict_types=1);

/*
 * Every word 2FA says, in both languages: the challenge, the enrolment, the recovery
 * codes and the mail. A key that is missing here is a bug and not a fallback (ADR-0005)
 * - lang/en/two_factor.php carries the same set.
 *
 * The words are the terminology table in specs/pr-2fa-words.md: "2FA" is the mechanism,
 * a "2FA-code" is what you type, an "authenticator-app" is the app on the phone and
 * "2FA-code per e-mail" is the mailed method. The old phrase is gone from this file, in
 * both languages, and tests/Functional/TwoFactor/TerminologyTest.php keeps it gone.
 */
return [
    'mail' => [
        'subject' => 'Je 2FA-code voor :brand',
        'salutation' => 'Hallo,',
        'intro' => 'Vul deze 2FA-code in op de pagina waar je net je wachtwoord hebt ingevuld:',
        'expires' => 'Deze 2FA-code werkt :minutes minuten en kan één keer gebruikt worden.',
        'ignore' => 'Heb je deze code niet aangevraagd? Dan kun je deze mail negeren; er verandert niets aan je account.',
        'footer' => 'Deze mail komt van :brand (:host). Er zit bewust geen link in: zonder de code opent niets.',
    ],

    'challenge' => [
        'title' => '2FA',
        'lede_app' => 'Vul de 2FA-code in die je authenticator-app nu laat zien.',
        'lede_email' => 'We hebben een 2FA-code per e-mail gestuurd naar :email.',
        'code' => '2FA-code',
        'code_help' => 'Zes cijfers.',
        'submit' => 'Doorgaan',
        'no_mail' => 'Geen mail gekregen?',
        'resend' => 'Stuur een nieuwe code',
        'resent' => 'We hebben een nieuwe code gestuurd.',
        'resend_limit' => 'Er zijn net al drie codes verstuurd. Probeer het over een kwartier opnieuw.',
        'too_many' => 'Te veel pogingen. Probeer het over 10 minuten opnieuw.',
        // One sentence for every refusal: a wrong code, an expired code and an account
        // without a code on file answer the same, so the page cannot be used to probe.
        'failed' => 'Die 2FA-code klopt niet of is verlopen.',
    ],

    'recovery' => [
        'title' => 'Herstelcode',
        'lede' => 'Heb je je authenticator-app of je mail niet bij de hand? Gebruik een van de tien herstelcodes die je bij het instellen hebt opgeslagen. Eén code werkt één keer.',
        'link' => 'Een herstelcode gebruiken',
        'code' => 'Herstelcode',
        'code_help' => 'Zoals je hem hebt opgeschreven, met of zonder streepjes.',
        'submit' => 'Doorgaan',
        'back' => 'Terug naar de 2FA-code',
        'enrolled_again' => 'Je herstelcode is gebruikt. Stel je 2FA opnieuw in, dan ben je weer klaar.',
        'failed' => 'Deze 2FA-code klopt niet of is verlopen.',
    ],

    'enrol' => [
        'title' => '2FA instellen',
        'lede' => '2FA (tweestapsverificatie): naast je wachtwoord vragen we een code. Kies hoe je die krijgt; je kunt het later wijzigen.',
        'lede_switch' => 'Je huidige 2FA is bevestigd. Kies de nieuwe methode.',
        'app_title' => 'Een authenticator-app',
        'app_explain' => 'Werkt zonder internet en zonder mail. Dit is de methode die het minst afhangt van iets anders.',
        'app_choose' => 'Authenticator-app gebruiken',
        'app_lede' => 'Scan de code met je authenticator-app (bijvoorbeeld Google Authenticator, 1Password of Aegis) en vul daarna de zes cijfers in.',
        'qr_alt' => 'QR-code om te scannen met je authenticator-app',
        'manual' => 'Scannen lukt niet? Vul deze sleutel met de hand in:',
        'email_title' => '2FA-code per e-mail',
        'email_explain' => 'Elke keer dat je inlogt sturen we een 2FA-code per e-mail naar je mailadres. Handig als je geen authenticator-app wilt gebruiken.',
        'email_choose' => '2FA-code per e-mail gebruiken',
        'email_lede' => 'We hebben een 2FA-code per e-mail gestuurd naar :email. Vul hem hieronder in.',
        'email_sent' => 'We hebben een 2FA-code per e-mail gestuurd.',
        'code' => '2FA-code',
        'confirm' => 'Bevestigen',
        'wrong_code' => 'Die 2FA-code klopt niet of is verlopen.',
        'back' => 'Andere methode kiezen',
        'codes_title' => 'Je herstelcodes',
        'codes_lede' => 'Tien codes, elk één keer te gebruiken. Bewaar ze buiten deze pagina, bijvoorbeeld in je wachtwoordmanager of op papier.',
        'codes_warning' => 'Je ziet deze codes nu één keer. Ben je ze kwijt, dan kan een beheerder je 2FA wissen en stel je opnieuw in.',
        'codes_saved' => 'Ik heb ze opgeslagen',
    ],

    'manage' => [
        'title' => '2FA wijzigen',
        'lede' => 'Vul eerst de 2FA-code van je huidige methode in. Daarna kies je een nieuwe.',
        'code' => 'Huidige 2FA-code',
        'code_help' => 'De code uit je authenticator-app of uit de mail die je net kreeg.',
        'submit' => 'Doorgaan',
    ],

    'panel' => [
        'section' => '2FA',
        'method_app' => 'Authenticator-app',
        'method_email' => '2FA-code per e-mail',
        'not_enrolled' => 'Nog niet ingesteld',
        'confirmed_at' => 'Bevestigd op :moment',
        'clear' => '2FA wissen',
        'clear_help' => 'Dit account stelt de 2FA bij de volgende keer inloggen opnieuw in. Je eigen 2FA wissen kan niet.',
        'clear_success' => 'De 2FA is gewist.',
        'clear_refused' => 'Je kunt je eigen 2FA niet wissen; vraag een andere beheerder.',
        'clear_confirm' => 'Weet je het zeker? Dit account moet daarna opnieuw instellen.',
    ],
];
