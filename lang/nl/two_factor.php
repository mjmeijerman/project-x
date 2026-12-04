<?php

declare(strict_types=1);

/*
 * Every word the second factor says, in both languages: the challenge, the enrolment,
 * the recovery codes and the mail. A key that is missing here is a bug and not a
 * fallback (ADR-0005) - lang/en/two_factor.php carries the same set.
 */
return [
    'mail' => [
        'subject' => 'Je inlogcode voor :brand',
        'salutation' => 'Hallo,',
        'intro' => 'Vul deze code in op de pagina waar je net je wachtwoord hebt ingevuld:',
        'expires' => 'De code werkt :minutes minuten en kan één keer gebruikt worden.',
        'ignore' => 'Heb je deze code niet aangevraagd? Dan kun je deze mail negeren; er verandert niets aan je account.',
        'footer' => 'Deze mail komt van :brand (:host). Er zit bewust geen link in: zonder de code opent niets.',
    ],

    'challenge' => [
        'title' => 'Tweede factor',
        'lede_app' => 'Vul de code in die je app nu laat zien.',
        'lede_email' => 'We hebben een code gestuurd naar :email.',
        'code' => 'Code',
        'code_help' => 'Zes cijfers.',
        'submit' => 'Doorgaan',
        'no_mail' => 'Geen mail gekregen?',
        'resend' => 'Stuur een nieuwe code',
        'resent' => 'We hebben een nieuwe code gestuurd.',
        'resend_limit' => 'Er zijn net al drie codes verstuurd. Probeer het over een kwartier opnieuw.',
        'too_many' => 'Te veel pogingen. Probeer het over 10 minuten opnieuw.',
        // One sentence for every refusal: a wrong code, an expired code and an account
        // without a factor answer the same, so the page cannot be used to probe.
        'failed' => 'Deze code klopt niet of is verlopen.',
    ],

    'recovery' => [
        'title' => 'Herstelcode',
        'lede' => 'Heb je je app of je mail niet bij de hand? Gebruik een van de tien herstelcodes die je bij het instellen hebt opgeslagen. Eén code werkt één keer.',
        'link' => 'Een herstelcode gebruiken',
        'code' => 'Herstelcode',
        'code_help' => 'Zoals je hem hebt opgeschreven, met of zonder streepjes.',
        'submit' => 'Doorgaan',
        'back' => 'Terug naar de code',
        'enrolled_again' => 'Je herstelcode is gebruikt. Stel je tweede factor opnieuw in, dan ben je weer klaar.',
        'failed' => 'Deze code klopt niet of is verlopen.',
    ],

    'enrol' => [
        'title' => 'Kies je tweede factor',
        'lede' => 'Naast je wachtwoord vragen we een code. Kies hoe je die krijgt; je kunt het later wijzigen.',
        'lede_switch' => 'Je huidige tweede factor is bevestigd. Kies de nieuwe methode.',
        'app_title' => 'Een app op je telefoon',
        'app_explain' => 'Werkt zonder internet en zonder mail. Dit is de methode die het minst afhangt van iets anders.',
        'app_choose' => 'App gebruiken',
        'app_lede' => 'Scan de code met je app (bijvoorbeeld Google Authenticator, 1Password of Aegis) en vul daarna de zes cijfers in.',
        'qr_alt' => 'QR-code om te scannen met je app',
        'manual' => 'Scannen lukt niet? Vul deze sleutel met de hand in:',
        'email_title' => 'Een code per mail',
        'email_explain' => 'Elke keer dat je inlogt sturen we een code naar je mailadres. Handig als je geen app wilt gebruiken.',
        'email_choose' => 'Mail gebruiken',
        'email_lede' => 'We hebben een code gestuurd naar :email. Vul hem hieronder in.',
        'email_sent' => 'We hebben een code gestuurd.',
        'code' => 'Code',
        'confirm' => 'Bevestigen',
        'wrong_code' => 'Deze code klopt niet of is verlopen.',
        'back' => 'Andere methode kiezen',
        'codes_title' => 'Je herstelcodes',
        'codes_lede' => 'Tien codes, elk één keer te gebruiken. Bewaar ze buiten deze pagina, bijvoorbeeld in je wachtwoordmanager of op papier.',
        'codes_warning' => 'Je ziet deze codes nu één keer. Ben je ze kwijt, dan kan een beheerder je tweede factor wissen en stel je opnieuw in.',
        'codes_saved' => 'Ik heb ze opgeslagen',
    ],

    'manage' => [
        'title' => 'Tweede factor wijzigen',
        'lede' => 'Vul eerst de code van je huidige methode in. Daarna kies je een nieuwe.',
        'code' => 'Huidige code',
        'code_help' => 'De code uit je app of uit de mail die je net kreeg.',
        'submit' => 'Doorgaan',
    ],

    'panel' => [
        'section' => 'Tweede factor',
        'method_app' => 'App',
        'method_email' => 'E-mail',
        'not_enrolled' => 'Nog niet ingesteld',
        'confirmed_at' => 'Bevestigd op :moment',
        'clear' => 'Tweede factor wissen',
        'clear_help' => 'Dit account stelt de tweede factor bij de volgende keer inloggen opnieuw in. Je eigen factor wissen kan niet.',
        'clear_success' => 'De tweede factor is gewist.',
        'clear_refused' => 'Je kunt je eigen tweede factor niet wissen; vraag een andere beheerder.',
        'clear_confirm' => 'Weet je het zeker? Dit account moet daarna opnieuw instellen.',
    ],
];
