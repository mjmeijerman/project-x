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
        // The page behind the landing page's primary action. Public on purpose: a visitor
        // whose invitation expired has nowhere else to ask for a new one.
        'request' => [
            'title' => 'Aanmelden met je uitnodiging',
            'explain' => 'Je opleider zet een account voor je klaar en stuurt je een uitnodiging per mail. Met de link in die mail kies je je wachtwoord.',
            'lost' => 'Uitnodiging kwijt of verlopen? Vul het e-mailadres in waarop je hem verwachtte, dan sturen we een nieuwe link.',
            'back' => 'Terug naar de startpagina',
        ],
        'subject' => 'Uitnodiging voor :brand',
        'salutation' => 'Hallo :name,',
        'intro' => ':brand heeft een account voor je klaargezet. Je hoeft alleen nog een wachtwoord te kiezen.',
        'cta' => 'Wachtwoord kiezen',
        'expires' => 'Deze link werkt tot :moment. Daarna kun je een nieuwe aanvragen.',
        'footer' => 'Deze mail is verstuurd door :brand (:host).',
        'ignore' => 'Heb je dit niet verwacht? Dan hoef je niets te doen: je kunt deze mail negeren.',
        'signature' => 'Groeten, :brand',
        'chosen' => 'Je wachtwoord is ingesteld. Log in om verder te gaan.',
        'resent' => 'Als dit adres bij ons bekend is, is er een nieuwe uitnodiging onderweg.',
        'title' => 'Kies je wachtwoord',
        'explain' => 'Welkom, :name. Kies een wachtwoord van minstens 12 tekens.',
        'password' => 'Wachtwoord',
        'confirmation' => 'Nog een keer',
        'submit' => 'Account aanmaken',
        'signed_in' => 'Je account is aangemaakt. Stel daarna je 2FA in.',
        'resend' => 'Stuur mij een nieuwe link',
        'email' => 'Je e-mailadres',
        'problem' => [
            'title' => 'Deze link werkt niet meer',
            'expired' => 'Deze uitnodiging is verlopen. Vraag hieronder een nieuwe link aan.',
            'used' => 'Deze uitnodiging is al gebruikt. Log in met het wachtwoord dat je hebt gekozen, of vraag een nieuwe link aan.',
        ],
    ],

    // The second mail: a course for an account that already works. No link, no token.
    'mail' => [
        'notice' => [
            'subject' => ':course staat voor je klaar bij :brand',
            'salutation' => 'Hallo :name,',
            'intro' => ':brand heeft je toegang gegeven tot de cursus :course. Je kunt met je bestaande wachtwoord inloggen; er verandert niets aan je account.',
            'cta' => 'Naar mijn cursussen',
            'signature' => 'Tot ziens, :brand',
            'footer' => 'Deze mail is verstuurd door :brand (:host).',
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
        'have_account' => 'Al een account?',
    ],

    'shell' => [
        'courses' => 'Mijn cursussen',
        'certificates' => 'Mijn certificaten',
        'language' => 'Taal',
        'mode' => 'Weergave',
        'light' => 'Licht',
        'dark' => 'Donker',
        'skip' => 'Naar de inhoud',
        'footer' => 'Een leeromgeving van :brand',
        // The credit under every page a person can reach: the sentence and the anchor are
        // one value, so a translator translates the words and the address cannot drift
        // away from the link it belongs to. It names the domain, not the person: that is
        // the address a visitor can act on, the name is not.
        'credit' => 'Gebouwd door <a href="https://markmeijerman.nl" target="_blank" rel="noopener noreferrer">markmeijerman.nl</a>',
        'greeting' => 'Hallo :name',
        'impersonating' => 'Je bent ingelogd als :name',
        'back_to_admin' => 'Terug naar beheer',
    ],

    'courses' => [
        'title' => 'Mijn cursussen',
        'empty' => 'Je hebt nog geen cursus. Zodra je een uitnodiging accepteert, staat je cursus hier.',
        'progress' => ':done van :total lessen',
        'progress_line' => ':done van :total lessen, quiz na elke les',
        'continue' => 'Verder leren',
        'start' => 'Beginnen',
        'review' => 'Terugkijken',
        'current' => 'Nu bezig',
        'open' => 'Openen',
        'back' => 'Terug naar mijn cursussen',
        'back_to_course' => 'Terug naar de cursus',
        'lessons' => 'Lessen',
        // De hele lijst vouwt dicht: een cursus van twintig lessen duwt anders de les waar je
        // komt bovenaan weg. De samenvatting zegt waar je staat, ook als de lijst dicht is.
        'lessons_done' => 'Lessen (:done van :total afgerond)',
        'lessons_done_now' => 'Lessen (:done van :total afgerond) · nu: :title',
        'lessons_here' => 'Les :position van :total · :title',
        // De les die je al hebt afgerond en de les die nu aan de beurt is: één regel in de
        // lesslijst, zodat je ziet waar je staat zonder de hele cursus te openen.
        'now' => 'Nu',
        'lesson_position' => 'Les :position van :total',
        'lesson_nav' => 'Verder in deze cursus',
        'previous_lesson' => 'Vorige les',
        'next_lesson' => 'Volgende les',
        // Een les die je intypt terwijl hij nog niet open is: de titel van de pagina, niet
        // de zin - de zin komt uit de weigeringsregel zelf.
        'lesson_locked_title' => 'Deze les is nog niet open',
        'open_lesson' => 'Verder met les :lesson',
        'mark_done' => 'Markeer als gedaan',
        'done' => 'Gedaan',
        'completed' => 'Deze cursus is afgerond.',
        // De hele lijst in één keer: een vinkje per regel zou zeggen dat de lerende die
        // voorwaarde al gehaald heeft, en dat weet de pagina niet.
        'lesson_completed' => 'Je hebt deze les afgerond.',
        'cancelled' => 'Deze cursus is niet meer beschikbaar.',
        // Verlaten: the learner's own way out. Not "verwijderen" - the course and the
        // certificate stay, only this person's access ends. The confirm names the course
        // and says what survives.
        'withdraw' => 'Deze cursus verlaten',
        'withdraw_confirm' => 'Weet je het zeker? Je verliest je toegang tot :course. Een certificaat dat je al hebt gehaald blijft geldig en blijft te openen.',
        'withdraw_submit' => 'Ja, cursus verlaten',
        'withdrawn' => 'Deze cursus staat niet meer in je lijst. Je certificaat blijft geldig.',
    ],

    'quiz' => [
        'lesson_questions' => 'Vragen bij deze les',
        'submit' => 'Antwoorden controleren',
        'correct' => 'goed',
        'incorrect' => 'nog niet',
        'your_answer' => 'Jouw antwoord',
        'right_answer' => 'Het juiste antwoord',
        'score' => ':correct van :total goed',
        'score_percent' => ':percent% goed',
        'exam_title' => 'Eindtoets',
        'exam_intro' => 'De eindtoets gaat over de hele cursus. Je hebt hem gehaald bij :pass_mark of meer.',
        'exam_start' => 'Eindtoets maken',
        'exam_locked' => 'Maak eerst alle lessen af; daarna opent de eindtoets.',
        'pass_mark' => 'Slagingsgrens',
        'best' => 'Beste resultaat',
        'attempts' => 'Pogingen',
        'passed' => 'Gehaald',
        'failed' => 'Niet gehaald',
        'retry_at' => 'Je kunt het opnieuw proberen vanaf :time.',
        // De knop die de vragen van de eindtoets terughaalt. De uitslag staat er al; dit is
        // de enige manier om de toets nog eens te zien, en de server weigert hem zolang er
        // geen nieuwe poging open is.
        'retake' => 'Opnieuw proberen',
        'certificate' => 'Bekijk je certificaat',
        'minutes' => ':minutes minuten',
        'objectives' => 'Wat je hier leert',
        'done_when' => 'Klaar als',
        'summary_empty' => 'Deze cursus heeft nog geen samenvatting.',
        // De hele lijst staat op één pagina; deze twee regels zeggen hoeveel er nog
        // open zijn, en verdwijnen zodra de laatste vraag beantwoord is.
        'answered' => ':answered van :total beantwoord',
        // Een keuze, geen zin: een les met één vraag las "Nog 1 vragen te gaan".
        'remaining' => '{1} Nog :count vraag te gaan|[2,*] Nog :count vragen te gaan',
        // Een les die nog niet aan de beurt is blijft leesbaar; alleen de knop wacht.
        // De regel, niet het lesnummer: elke dichte regel noemde dezelfde les, en een
        // lesnummer zegt de lerende niets. Meervoud zodra er meer dan één les wacht.
        'locked_lesson' => 'Rond eerst de voorgaande les af',
        'locked_lessons' => 'Rond eerst de voorgaande lessen af',
        'to_exam' => 'Naar de eindtoets',
    ],

    'certificates' => [
        'title' => 'Mijn certificaten',
        'empty' => 'Je hebt nog geen certificaat. Rond een cursus af en het verschijnt hier.',
        'number' => 'Nummer',
        'course' => 'Cursus',
        'issued' => 'Afgegeven',
        'revoked' => 'Ingetrokken',
        'check' => 'Openen',
        'new_tab' => 'Opent in een nieuw tabblad',
    ],
];
