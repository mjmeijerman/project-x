<?php

declare(strict_types=1);

/*
 * One sentence per domain error code (ADR-0005: the admin overrides a value, never a
 * key). The key is the code the exception carries, so code and copy cannot drift:
 * `vakproef:translations:sync` puts these rows in the translations table, and a
 * customer changes the wording without a deploy.
 */

return [
    // Catalog
    'archived_course_cannot_be_edited' => 'Deze cursus is gearchiveerd en kan niet meer worden gewijzigd.',
    'course_already_archived' => 'Deze cursus is al gearchiveerd.',
    'course_already_published' => 'Deze cursus is al gepubliceerd.',
    'course_has_no_lessons' => 'Deze cursus heeft nog geen lessen, dus er valt niets te publiceren.',
    'course_not_found' => 'Deze cursus bestaat niet of niet meer.',
    'invalid_course_code' => 'Deze cursuscode is ongeldig.',
    'invalid_course_title' => 'Een cursus heeft een titel nodig.',
    'empty_translation' => 'Een vertaling mag niet leeg zijn.',
    'unknown_content_field' => 'Dit veld bestaat niet voor dit soort inhoud.',
    'incomplete_translation' => 'Deze inhoud is nog niet in elke taal ingevuld.',
    'invalid_question' => 'Deze vraag is niet geldig.',
    'invalid_pass_mark' => 'De slagingsgrens moet tussen 1 en 100 procent liggen.',
    'question_set_not_found' => 'Deze vragenset bestaat niet.',
    'invalid_lesson_minutes' => 'Een les duurt tussen 1 en 600 minuten.',
    'content_not_found' => 'Deze inhoud hoort niet bij deze cursus.',
    'invalid_curriculum' => 'De opbouw van deze cursus is ongeldig.',
    'invalid_lesson_title' => 'Een les heeft een titel nodig.',
    'invalid_prerequisite' => 'Deze voorwaarde tussen twee lessen is ongeldig.',
    'lesson_already_in_course' => 'Deze les zit al in de cursus.',
    'lesson_not_in_course' => 'Deze les hoort niet bij deze cursus.',
    'prerequisite_would_break' => 'Een andere les heeft deze les nodig, dus hij kan niet weg.',
    'published_course_cannot_be_edited' => 'Een gepubliceerde cursus kan geen les meer verliezen.',

    // Enrollment
    'lesson_requires_quiz' => 'Deze les heeft vragen; beantwoord ze om de les af te ronden.',
    'exam_not_available' => 'De eindtoets opent zodra alle lessen gedaan zijn.',
    'quiz_not_found' => 'Deze vragenlijst bestaat niet.',
    'answer_incomplete' => 'Vraag :question is nog niet beantwoord.',
    'attempt_too_soon' => 'Je kunt het zo meteen opnieuw proberen.',
    'course_not_published' => 'Deze cursus is nog niet gepubliceerd, dus je kunt je er niet voor inschrijven.',
    'enrollment_not_active' => 'Deze inschrijving is niet meer actief.',
    'enrollment_not_found' => 'Deze inschrijving bestaat niet of niet meer.',
    'lesson_already_completed' => 'Deze les is al afgerond.',
    'invalid_learner_name' => 'Een deelnemer heeft een naam nodig, en die mag geen vreemde tekens bevatten.',
    'lesson_not_in_curriculum' => 'Deze les hoort niet bij de cursus van deze inschrijving.',
    'prerequisites_not_met' => 'De lessen die aan deze les voorafgaan zijn nog niet afgerond.',
    'lesson_out_of_order' => 'Rond eerst les :lesson af.',

    // Certification
    'certificate_already_issued' => 'Deze deelnemer heeft al een certificaat voor deze cursus.',
    'certificate_already_revoked' => 'Dit certificaat is al ingetrokken.',
    'certificate_issued_before_completion' => 'Een certificaat kan niet worden afgegeven voordat de cursus is afgerond.',
    'certificate_not_found' => 'Dit certificaat bestaat niet of niet meer.',
    'invalid_certificate_holder' => 'Een certificaat heeft de naam van de deelnemer nodig.',
    'invalid_certificate_reference' => 'Deze referentie op het certificaat is ongeldig.',
    'invalid_revocation_reason' => 'Geef een reden op waarom dit certificaat wordt ingetrokken.',

    // Trainee
    'trainee_already_in_course' => 'Deze deelnemer zit al in deze cursus.',
    'email_already_in_use' => 'Er bestaat al een deelnemer met dit e-mailadres. Gebruik ’opnieuw uitnodigen’ in plaats van een nieuwe uitnodiging.',
    'invalid_email' => 'Dit e-mailadres is ongeldig.',
    'invalid_trainee_name' => 'Een deelnemer heeft een naam van 2 tot 120 tekens nodig.',
    'invitation_already_used' => 'Deze uitnodiging is al gebruikt. Vraag een nieuwe link aan.',
    'invitation_expired' => 'Deze uitnodiging is verlopen. Vraag een nieuwe link aan.',
    'invitation_not_found' => 'Deze uitnodigingslink werkt niet meer. Vraag een nieuwe link aan.',
    'trainee_already_active' => 'Deze deelnemer heeft al een account en hoeft geen nieuwe uitnodiging.',

    // Shared
    // The admin sees this on a page, so it says what to do, not how the chain works.
    'event_chain_too_deep' => 'Deze stap volgde te veel andere stappen op. Probeer het opnieuw; blijft het misgaan, meld het bij de beheerder.',
    'invalid_theme' => 'De huisstijl van deze omgeving is ongeldig.',
    'invalid_translation_key' => 'Deze vertaalsleutel is ongeldig.',
    'unknown_instance' => 'Deze omgeving is niet bekend.',
    'unsupported_locale' => 'Deze taal wordt niet ondersteund.',
    'admin_email_already_in_use' => 'Deze beheerder bestaat al.',
    'account_not_found' => 'Dit account bestaat niet (meer).',
    'relayed_fact_refused' => 'Deze stap is geweigerd. Het bericht staat op mislukt op de pagina Outbox.',
    // Access: the two verbs refuse in a sentence, never with a hidden button.
    'self_removal_refused' => 'Je kunt je eigen account niet intrekken of verwijderen. Laat een andere beheerder dat doen.',
    'last_admin_refused' => 'Dit is de laatste actieve beheerder; deze omgeving zou daarna geen ingang meer hebben. Nodig eerst een tweede beheerder uit.',
    'removal_confirmation_mismatch' => 'Het getypte e-mailadres komt niet overeen met dit account.',
    'trainee_has_active_enrolment' => 'Deze deelnemer staat nog ingeschreven voor :course; trek die inschrijving eerst in.',
    // The second factor: the two sentences a person can actually hit.
    'two_factor_not_enrolled' => 'Je hebt je tweede factor nog niet ingesteld.',
    'cannot_clear_own_two_factor' => 'Je kunt je eigen tweede factor niet wissen; vraag een andere beheerder.',
];
