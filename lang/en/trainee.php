<?php

declare(strict_types=1);

/*
 * The English twin of lang/nl/trainee.php. Same keys, same order.
 */

return [
    'title' => 'Trainees',

    'invitation' => [
        'subject' => 'Invitation to :brand',
        'salutation' => 'Hello :name,',
        'intro' => ':brand has set up an account for you. All that is left is choosing a password.',
        'cta' => 'Choose your password',
        'expires' => 'This link works until :moment. After that, just ask for a new one.',
        'footer' => ':brand — sent from :host',
        'ignore' => 'Did not expect this? Then there is nothing to do and you can throw this mail away.',
        'signature' => 'Regards, :brand',
        'chosen' => 'Your password is set. Sign in to continue.',
        'resent' => 'If this address is known to us, a new invitation is on its way.',
        'title' => 'Choose your password',
        'explain' => 'Welcome, :name. Choose a password of at least 12 characters.',
        'password' => 'Password',
        'confirmation' => 'Once more',
        'submit' => 'Create account',
        'resend' => 'Send me a new link',
        'email' => 'Your email address',
        'problem' => [
            'title' => 'This link no longer works',
            'expired' => 'This invitation has expired. Ask for a new link below.',
            'used' => 'This invitation has already been used. Sign in with the password you chose, or ask for a new link.',
        ],
    ],

    'login' => [
        'title' => 'Sign in',
        'explain' => 'Sign in with the email address the invitation was sent to.',
        'email' => 'Email address',
        'password' => 'Password',
        'submit' => 'Sign in',
        'failed' => 'That combination of email address and password is not right.',
        'throttle' => 'Too many attempts. Try again in :seconds seconds.',
        'logout' => 'Sign out',
        'no_account' => 'No account yet? An invitation arrives by mail from your trainer.',
    ],

    'shell' => [
        'courses' => 'My courses',
        'certificates' => 'My certificates',
        'language' => 'Language',
        'mode' => 'Appearance',
        'light' => 'Light',
        'dark' => 'Dark',
        'skip' => 'Skip to the content',
        'footer' => 'A learning environment by :brand',
        'greeting' => 'Hello :name',
    ],

    'courses' => [
        'title' => 'My courses',
        'empty' => 'You have no course yet. As soon as you accept an invitation, your course appears here.',
        'progress' => ':done of :total lessons',
        'progress_line' => ':done of :total lessons, a quiz after each lesson',
        'continue' => 'Keep going',
        'start' => 'Start',
        'review' => 'Look back',
        'current' => 'In progress',
        'open' => 'Open',
        'back' => 'Back to my courses',
        'lessons' => 'Lessons',
        'mark_done' => 'Mark as done',
        'done' => 'Done',
        'completed' => 'This course is completed.',
        'cancelled' => 'This course is no longer available.',
    ],

    'quiz' => [
        'lesson_questions' => 'Questions for this lesson',
        'submit' => 'Check my answers',
        'correct' => 'correct',
        'incorrect' => 'not yet',
        'your_answer' => 'Your answer',
        'right_answer' => 'The right answer',
        'score' => ':correct of :total correct',
        'exam_title' => 'Final exam',
        'exam_intro' => 'The final exam covers the whole course. You pass with :pass_mark or more.',
        'exam_start' => 'Take the final exam',
        'exam_locked' => 'Finish every lesson first; the exam opens after that.',
        'pass_mark' => 'Pass mark',
        'best' => 'Best result',
        'attempts' => 'Attempts',
        'passed' => 'Passed',
        'failed' => 'Not passed',
        'retry_at' => 'You can try again from :time.',
        'certificate' => 'View your certificate',
        'minutes' => ':minutes minutes',
        'objectives' => 'What you learn here',
        'done_when' => 'Done when',
        'summary_empty' => 'This course has no summary yet.',
        'step' => 'Question :current of :total',
        'next' => 'Next question',
        'previous' => 'Previous question',
        'single_page' => 'All questions on one page',
    ],

    'certificates' => [
        'title' => 'My certificates',
        'empty' => 'You have no certificate yet. Finish a course and it appears here.',
        'number' => 'Number',
        'course' => 'Course',
        'issued' => 'Issued',
        'revoked' => 'Revoked',
        'check' => 'Open',
    ],
];
