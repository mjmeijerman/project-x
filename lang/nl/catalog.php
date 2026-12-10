<?php

declare(strict_types=1);

return [
    'title' => 'Cursussen',

    'field.code' => 'Code',
    'field.title_nl' => 'Titel (Nederlands)',
    'field.title_en' => 'Titel (Engels)',
    'course_title' => 'Titel',
    // The panel names the language and the field a publish refusal is about, because the
    // domain message carries a uuid and English and is meant for a log.
    'publish_refusal.incomplete' => 'Deze cursus heeft nog geen :field in :locale.',
    'publish_refusal.action' => 'Tekst invullen',
    'content_field.title' => 'titel',
    'content_field.summary' => 'samenvatting',
    'content_field.body' => 'lesinhoud',
    'content_field.objectives' => 'leerdoelen',
    'content_field.done_when' => 'klaar-als-lijst',
    'content_field.prompt' => 'vraagtekst',
    'content_field.explanation' => 'uitleg',
    'content_field.label' => 'antwoord',
    // A question is authored twice, once per language: the label says which one, the
    // way the title and summary fields already do.
    'field.question_nl' => 'Vraag (Nederlands)',
    'field.question_en' => 'Vraag (Engels)',
    'field.answer_nl' => 'Antwoord (Nederlands)',
    'field.answer_en' => 'Antwoord (Engels)',
    'field.explanation_nl' => 'Uitleg bij de foute antwoorden (Nederlands)',
    'field.explanation_en' => 'Uitleg bij de foute antwoorden (Engels)',
    'lesson_add' => 'Les toevoegen',
    // "in het Engels", not "in Engels": the sentence is a Dutch sentence first.
    'locale.nl' => 'het Nederlands',
    'locale.en' => 'het Engels',
    'published' => 'Gepubliceerd',
    'archived' => 'Gearchiveerd',
    'lessons' => 'Lessen',
    'no_lessons' => 'Deze cursus heeft nog geen lessen.',
    'position' => 'Volgorde',
    'lesson_title' => 'Titel',
    'course_content' => 'Cursustekst',
    'lesson_content' => 'Lestekst',
    'summary' => 'Samenvatting',
    'lesson_body' => 'Inhoud',
    'objectives' => 'Wat je hier leert',
    'done_when' => 'Klaar als',
    'one_per_line' => 'Eén punt per regel.',
    'questions' => 'Vragen',
    'questions_for' => 'Bij welke les?',
    'exam' => 'Eindtoets',
    'options' => 'Antwoorden',
    'correct' => 'Dit is het goede antwoord',
    'pass_mark' => 'Slaaggrens in procenten',
    'add_question' => 'Vraag toevoegen',
    'question_needs_options' => 'Een vraag heeft twee tot vijf antwoorden.',
    'question_needs_one_correct' => 'Precies één antwoord per vraag is het goede.',
    'minutes' => 'Duur in minuten',
    // The panel action that invites somebody. Deliberately not the mail's CTA: that one
    // says what the trainee does ("Wachtwoord kiezen"), this one says what the admin does.
    'invite' => 'Uitnodigen voor deze cursus',
    'publish_action' => 'Publiceren',
    'archive_action' => 'Archiveren',
    'invite_submit' => 'Uitnodiging versturen',
    // Said on the disabled action: why there is nobody to invite yet.
    'invite_needs_published' => 'Publiceer de cursus om deelnemers uit te nodigen',
    'invite_name' => 'Naam van de deelnemer',
    'invite_email' => 'E-mailadres van de deelnemer',
    // The two-mode long-text editor. The mode is an author's preference, the source is
    // markdown, and the preview is the same renderer the trainee's page uses.
    'text_mode' => 'Bewerk als',
    'text_mode_markdown' => 'Markdown',
    'text_mode_visual' => 'Visueel',
    'markdown_help' => 'Markdown: koppen, lijsten, codeblokken en links. De voorbeeldweergave eronder is de pagina van de deelnemer.',
    'markdown_preview' => 'Voorbeeld',
    'markdown_renders_nothing' => 'Deze tekst levert geen leesbare inhoud op. Schrijf gewone tekst, of een kop, lijst of codeblok.',
    'text_too_long' => 'Deze tekst is te lang; het maximum is :max tekens.',
    'visual_refused' => 'Deze tekst bevat opmaak die de visuele editor niet kan bewaren — bewerk hem als Markdown',
    'invite_sent' => 'Uitnodiging verstuurd naar :email.',
    'invite_already_enrolled' => 'Deze deelnemer zit al in deze cursus.',

    /*
     * The front door, for somebody who is not signed in yet.
     *
     * Every sentence here is a promise the build keeps: lessons at your own pace, a check
     * per lesson, a final exam and a certificate with a number a stranger can verify on this
     * instance. Nothing is said about a PDF, an export or a course nobody can open - the
     * page that used to promise those is the one this copy replaces.
     */
    'landing' => [
        'promise' => 'Opleiden tot vakbekwaam, met een certificaat dat iedereen kan controleren.',
        'lede' => 'Volg de lessen in je eigen tempo, maak de eindtoets en ontvang je certificaat: met een nummer, een datum en een openbare pagina waar je werkgever het kan controleren.',
        'cta_help' => 'Je opleider stuurt je een uitnodiging per mail. Met de link in die mail kies je een wachtwoord en begin je.',
        'proof_title' => 'Wat je krijgt',
        'proof' => [
            'learner_title' => 'Als deelnemer',
            'lessons' => 'Lessen in je eigen tempo, met een korte check na elke les. Je voortgang blijft bewaard.',
            'exam' => 'Een eindtoets die pas opengaat als je alle lessen hebt gedaan.',
            'certificate' => 'Een certificaat met een nummer en een einddatum, dat je werkgever op deze omgeving controleert.',
            'admin_title' => 'Als beheerder',
            'courses' => 'Cursussen samenstellen, van les tot eindtoets, en publiceren zodra ze klaar zijn.',
            'invitations' => 'Deelnemers per mail uitnodigen; zij kiezen zelf hun wachtwoord.',
            'certificates' => 'Certificaten die verlopen, en die je met een reden kunt intrekken.',
        ],
        'courses_note' => 'Deze cursussen gaan open met een uitnodiging van je opleider.',
        'course_invite_only' => 'Alleen met een uitnodiging',
        // The demo band under the hero: a visitor who is not here for a course but for an
        // environment of their own. A label, a heading, one sentence and one mail action;
        // the address is a key of its own so no view builds the mailto by hand. Calm on
        // purpose - an invitation, not an advertisement.
        'demo' => [
            'label' => 'Demo',
            'heading' => 'Deze omgeving is een demo',
            'body' => 'Wil je zelf een online leeromgeving voor je bedrijf, of eerst een demo zien?',
            'action' => 'Vraag een demo aan',
            'email' => 'vakproef@markmeijerman.nl',
        ],
        'footer_contact' => 'Vragen over je opleiding? Je opleider helpt je verder.',
        // The two pages that are not a page. Their words live here because the errors file
        // is the domain's own catalogue - one sentence per exception code, and a test pins
        // that key set to the codes - so a page-level sentence has no place there.
        'page_back' => 'Terug naar de startpagina',
        'page_missing' => [
            'title' => 'Deze pagina bestaat niet (meer)',
            'explain' => 'Misschien is de link oud, of staat er een typefout in het adres. De startpagina wijst je de weg.',
        ],
        'page_forbidden' => [
            'title' => 'Hier kom je met dit account niet in',
            'explain' => 'Deze pagina hoort bij een account met andere rechten. Werk je in beheer, log dan in met je beheerdersaccount.',
        ],
    ],
];
