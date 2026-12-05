<?php

declare(strict_types=1);

/*
 * One sentence per domain error code (ADR-0005: the admin overrides a value, never a
 * key). The key is the code the exception carries, so code and copy cannot drift.
 */

return [
    // Catalog
    'archived_course_cannot_be_edited' => 'This course is archived and cannot change any more.',
    'course_already_archived' => 'This course is already archived.',
    'course_already_published' => 'This course is already published.',
    'course_has_no_lessons' => 'This course has no lessons yet, so there is nothing to publish.',
    'course_not_found' => 'This course does not exist or no longer does.',
    'invalid_course_code' => 'This course code is invalid.',
    'invalid_course_title' => 'A course needs a title.',
    'empty_translation' => 'A translation cannot be empty.',
    'unknown_content_field' => 'That field does not exist for this kind of content.',
    'incomplete_translation' => 'This content is not filled in for every language yet.',
    'invalid_question' => 'This question is not valid.',
    'invalid_pass_mark' => 'The pass mark must be between 1 and 100 percent.',
    'question_set_not_found' => 'That question set does not exist.',
    'invalid_lesson_minutes' => 'A lesson lasts between 1 and 600 minutes.',
    'content_not_found' => 'This content does not belong to this course.',
    'invalid_curriculum' => 'The structure of this course is invalid.',
    'invalid_lesson_title' => 'A lesson needs a title.',
    'invalid_prerequisite' => 'This prerequisite between two lessons is invalid.',
    'lesson_already_in_course' => 'This lesson is already part of the course.',
    'lesson_not_in_course' => 'This lesson does not belong to this course.',
    'prerequisite_would_break' => 'Another lesson needs this lesson, so it cannot go.',
    'published_course_cannot_be_edited' => 'A published course cannot lose a lesson.',

    // Enrollment
    'lesson_requires_quiz' => 'This lesson has questions; answer them to finish the lesson.',
    'exam_not_available' => 'The final exam opens as soon as every lesson is done.',
    'quiz_not_found' => 'That quiz does not exist.',
    'answer_incomplete' => 'Question :question has not been answered yet.',
    'attempt_too_soon' => 'You can try again shortly.',
    'course_not_published' => 'This course is not published yet, so a participant cannot enrol in it.',
    'enrollment_not_active' => 'This enrollment is no longer active.',
    'enrollment_not_found' => 'This enrollment does not exist or no longer does.',
    'lesson_already_completed' => 'This lesson was already completed.',
    'invalid_learner_name' => 'A participant needs a name, and it cannot contain control characters.',
    'lesson_not_in_curriculum' => 'This lesson is not part of the course of this enrollment.',
    'prerequisites_not_met' => 'The lessons that come before this one are not completed yet.',
    'lesson_out_of_order' => 'Finish lesson :lesson first.',

    // Certification
    'certificate_already_issued' => 'This participant already holds a certificate for this course.',
    'certificate_already_revoked' => 'This certificate has already been revoked.',
    'certificate_issued_before_completion' => 'A certificate cannot be issued before the course was completed.',
    'certificate_not_found' => 'This certificate does not exist, or no longer exists.',
    'invalid_certificate_holder' => 'A certificate needs the name of the participant it belongs to.',
    'invalid_certificate_reference' => 'This reference on the certificate is not valid.',
    'invalid_revocation_reason' => 'Give a reason for revoking this certificate.',

    // Trainee
    'trainee_already_in_course' => 'This participant is already in this course.',
    'email_already_in_use' => 'A participant with this email address already exists. Use “invite again” instead of a new invitation.',
    'invalid_email' => 'This email address is not valid.',
    'invalid_trainee_name' => 'A participant needs a name of 2 to 120 characters.',
    'invitation_already_used' => 'This invitation has already been used. Ask for a new link.',
    'invitation_expired' => 'This invitation has expired. Ask for a new link.',
    'invitation_not_found' => 'This invitation link no longer works. Ask for a new link.',
    'trainee_already_active' => 'This participant already has an account and needs no new invitation.',

    // Shared
    // The admin reads this on a page: it says what to do, not how the chain works. The
    // Dutch sentence was rewritten in the sweep and this one was left behind.
    'event_chain_too_deep' => 'One step followed too many others. Try again; if it keeps failing, tell your administrator.',
    'invalid_theme' => 'The theme of this instance is invalid.',
    'invalid_translation_key' => 'This translation key is invalid.',
    'unknown_instance' => 'This instance is not known.',
    'unsupported_locale' => 'This language is not supported.',
    'admin_email_already_in_use' => 'This administrator already exists.',
    'account_not_found' => 'This account does not exist (any more).',
    'relayed_fact_refused' => 'This step was refused; the message is marked failed in the outbox.',
    // Access: the two verbs refuse in a sentence, never with a hidden button.
    'self_removal_refused' => 'You cannot revoke or delete your own account. Ask another admin to do it.',
    'last_admin_refused' => 'This is the last active admin; the instance would have no way in afterwards. Invite a second admin first.',
    'removal_confirmation_mismatch' => 'The email address you typed does not match this account.',
    'trainee_has_active_enrolment' => 'This participant still holds a seat in :course; withdraw that enrollment first.',
    'two_factor_not_enrolled' => 'You have not set up your 2FA yet.',
    'cannot_clear_own_two_factor' => 'You cannot clear your own 2FA; ask another admin.',
];
