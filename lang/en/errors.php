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
    'invalid_curriculum' => 'The structure of this course is invalid.',
    'invalid_lesson_title' => 'A lesson needs a title.',
    'invalid_prerequisite' => 'This prerequisite between two lessons is invalid.',
    'lesson_already_in_course' => 'This lesson is already part of the course.',
    'lesson_not_in_course' => 'This lesson does not belong to this course.',
    'prerequisite_would_break' => 'Another lesson needs this lesson, so it cannot go.',
    'published_course_cannot_be_edited' => 'A published course cannot lose a lesson.',

    // Enrollment
    'course_not_published' => 'This course is not published yet, so a learner cannot enrol in it.',
    'enrollment_not_active' => 'This enrollment is no longer active.',
    'enrollment_not_found' => 'This enrollment does not exist or no longer does.',
    'lesson_already_completed' => 'This lesson was already completed.',
    'invalid_learner_name' => 'A learner needs a name, and it cannot contain control characters.',
    'lesson_not_in_curriculum' => 'This lesson is not part of the course of this enrollment.',
    'prerequisites_not_met' => 'The lessons that come before this one are not completed yet.',

    // Certification
    'certificate_already_issued' => 'This learner already holds a certificate for this course.',
    'certificate_already_revoked' => 'This certificate has already been revoked.',
    'certificate_issued_before_completion' => 'A certificate cannot be issued before the course was completed.',
    'certificate_not_found' => 'This certificate does not exist, or no longer exists.',
    'invalid_certificate_holder' => 'A certificate needs the name of the learner it belongs to.',
    'invalid_certificate_number' => 'This certificate number is not valid.',
    'invalid_revocation_reason' => 'Give a reason for revoking this certificate.',

    // Trainee
    'email_already_in_use' => 'A trainee with this email address already exists. Use "invite again" instead of a new invitation.',
    'invalid_email' => 'This email address is not valid.',
    'invalid_trainee_name' => 'A trainee needs a name of 2 to 120 characters.',
    'invitation_already_used' => 'This invitation has already been used. Ask for a new link.',
    'invitation_expired' => 'This invitation has expired. Ask for a new link.',
    'invitation_not_found' => 'This invitation link no longer works. Ask for a new link.',
    'trainee_already_active' => 'This trainee already has an account and needs no new invitation.',

    // Shared
    'event_chain_too_deep' => 'Handling this event nests too deep.',
    'invalid_theme' => 'The theme of this instance is invalid.',
    'invalid_translation_key' => 'This translation key is invalid.',
    'unknown_instance' => 'This instance is not known.',
    'unsupported_locale' => 'This language is not supported.',
];
