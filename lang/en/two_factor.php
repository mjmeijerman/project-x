<?php

declare(strict_types=1);

/*
 * Every word the second factor says, in both languages: the challenge, the enrolment,
 * the recovery codes and the mail. Kept in step with lang/nl/two_factor.php by a test.
 */
return [
    'mail' => [
        'subject' => 'Your sign-in code for :brand',
        'salutation' => 'Hello,',
        'intro' => 'Enter this code on the page where you just typed your password:',
        'expires' => 'The code works for :minutes minutes and can be used once.',
        'ignore' => 'Did not ask for this code? You can ignore this mail; nothing about your account changes.',
        'footer' => 'This mail comes from :brand (:host). There is deliberately no link: nothing opens without the code.',
    ],

    'challenge' => [
        'title' => 'Second factor',
        'lede_app' => 'Enter the code your app is showing now.',
        'lede_email' => 'We sent a code to :email.',
        'code' => 'Code',
        'code_help' => 'Six digits.',
        'submit' => 'Continue',
        'no_mail' => 'No mail?',
        'resend' => 'Send a new code',
        'resent' => 'We sent a new code.',
        'resend_limit' => 'Three codes just went out. Try again in fifteen minutes.',
        'too_many' => 'Too many attempts. Try again in 10 minutes.',
        'failed' => 'This code is wrong or has expired.',
    ],

    'recovery' => [
        'title' => 'Recovery code',
        'lede' => 'No app and no mail at hand? Use one of the ten recovery codes you saved when you set this up. One code works once.',
        'link' => 'Use a recovery code',
        'code' => 'Recovery code',
        'code_help' => 'As you wrote it down, with or without dashes.',
        'submit' => 'Continue',
        'back' => 'Back to the code',
        'enrolled_again' => 'Your recovery code was used. Set your second factor again and you are done.',
        'failed' => 'This code is wrong or has expired.',
    ],

    'enrol' => [
        'title' => 'Choose your second factor',
        'lede' => 'Next to your password we ask for a code. Choose how you get it; you can change it later.',
        'lede_switch' => 'Your current second factor is confirmed. Choose the new method.',
        'app_title' => 'An app on your phone',
        'app_explain' => 'Works without internet and without mail. This is the method that depends on the least.',
        'app_choose' => 'Use an app',
        'app_lede' => 'Scan the code with your app (Google Authenticator, 1Password or Aegis, for example) and then enter the six digits.',
        'qr_alt' => 'QR code to scan with your app',
        'manual' => 'Cannot scan? Type this key by hand:',
        'email_title' => 'A code by mail',
        'email_explain' => 'Every time you sign in we mail a code to your address. Useful if you would rather not use an app.',
        'email_choose' => 'Use mail',
        'email_lede' => 'We sent a code to :email. Enter it below.',
        'email_sent' => 'We sent a code.',
        'code' => 'Code',
        'confirm' => 'Confirm',
        'wrong_code' => 'This code is wrong or has expired.',
        'back' => 'Choose another method',
        'codes_title' => 'Your recovery codes',
        'codes_lede' => 'Ten codes, each usable once. Keep them somewhere other than this page, in your password manager or on paper.',
        'codes_warning' => 'You see these codes once. If you lose them, an admin can clear your second factor and you set it up again.',
        'codes_saved' => 'I have saved them',
    ],

    'manage' => [
        'title' => 'Change your second factor',
        'lede' => 'First enter the code from your current method. Then choose a new one.',
        'code' => 'Current code',
        'code_help' => 'The code from your app or from the mail you just received.',
        'submit' => 'Continue',
    ],

    'panel' => [
        'section' => 'Second factor',
        'method_app' => 'App',
        'method_email' => 'E-mail',
        'not_enrolled' => 'Not set up yet',
        'confirmed_at' => 'Confirmed on :moment',
        'clear' => 'Clear second factor',
        'clear_help' => 'This account sets it up again at its next sign-in. You cannot clear your own second factor.',
        'clear_success' => 'The second factor was cleared.',
        'clear_refused' => 'You cannot clear your own second factor; ask another admin.',
        'clear_confirm' => 'Are you sure? This account has to set it up again.',
    ],
];
