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
];
