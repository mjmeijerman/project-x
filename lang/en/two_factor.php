<?php

declare(strict_types=1);

/*
 * Every word 2FA says, in both languages: the challenge, the enrolment, the recovery
 * codes and the mail. Kept in step with lang/nl/two_factor.php by a test.
 *
 * The words are the terminology table in specs/pr-2fa-words.md: "2FA" is the mechanism,
 * a "2FA code" is what you type, an "authenticator app" is the app on the phone and
 * "2FA code by e-mail" is the mailed method.
 */
return [
    'mail' => [
        'subject' => 'Your 2FA code for :brand',
        'salutation' => 'Hello,',
        'intro' => 'Enter this 2FA code on the page where you just typed your password:',
        'expires' => 'This 2FA code works for :minutes minutes and can be used once.',
        'ignore' => 'Did not ask for this code? You can ignore this mail; nothing about your account changes.',
        'footer' => 'This mail comes from :brand (:host). There is deliberately no link: nothing opens without the code.',
    ],

    'challenge' => [
        'title' => '2FA',
        'lede_app' => 'Enter the 2FA code your authenticator app is showing now.',
        'lede_email' => 'We sent a 2FA code by e-mail to :email.',
        'code' => '2FA code',
        'code_help' => 'Six digits.',
        'submit' => 'Continue',
        'no_mail' => 'No mail?',
        'resend' => 'Send a new code',
        'resent' => 'We sent a new code.',
        'resend_limit' => 'Three codes just went out. Try again in fifteen minutes.',
        'too_many' => 'Too many attempts. Try again in 10 minutes.',
        'failed' => 'This 2FA code is wrong or has expired.',
    ],

    'recovery' => [
        'title' => 'Recovery code',
        'lede' => 'No authenticator app and no mail at hand? Use one of the ten recovery codes you saved when you set this up. One code works once.',
        'link' => 'Use a recovery code',
        'code' => 'Recovery code',
        'code_help' => 'As you wrote it down, with or without dashes.',
        'submit' => 'Continue',
        'back' => 'Back to the 2FA code',
        'enrolled_again' => 'Your recovery code was used. Set up your 2FA again and you are done.',
        'failed' => 'This 2FA code is wrong or has expired.',
    ],

    'enrol' => [
        'title' => 'Set up 2FA',
        'lede' => '2FA (two-step verification): next to your password we ask for a code. Choose how you get it; you can change it later.',
        'lede_switch' => 'Your current 2FA is confirmed. Choose the new method.',
        'app_title' => 'An authenticator app',
        'app_explain' => 'Works without internet and without mail. This is the method that depends on the least.',
        'app_choose' => 'Use an authenticator app',
        'app_lede' => 'Scan the code with your authenticator app (Google Authenticator, 1Password or Aegis, for example) and then enter the six digits.',
        'qr_alt' => 'QR code to scan with your authenticator app',
        'manual' => 'Cannot scan? Type this key by hand:',
        'email_title' => '2FA code by e-mail',
        'email_explain' => 'Every time you sign in we mail a 2FA code by e-mail to your address. Useful if you would rather not use an authenticator app.',
        'email_choose' => 'Use a 2FA code by e-mail',
        'email_lede' => 'We sent a 2FA code by e-mail to :email. Enter it below.',
        'email_sent' => 'We sent a 2FA code by e-mail.',
        'code' => '2FA code',
        'confirm' => 'Confirm',
        'wrong_code' => 'This 2FA code is wrong or has expired.',
        'back' => 'Choose another method',
        'codes_title' => 'Your recovery codes',
        'codes_lede' => 'Ten codes, each usable once. Keep them somewhere other than this page, in your password manager or on paper.',
        'codes_warning' => 'You see these codes once. If you lose them, an admin can clear your 2FA and you set it up again.',
        'codes_saved' => 'I have saved them',
    ],

    'manage' => [
        'title' => 'Change your 2FA',
        'lede' => 'First enter the 2FA code from your current method. Then choose a new one.',
        'code' => 'Current 2FA code',
        'code_help' => 'The code from your authenticator app or from the mail you just received.',
        'submit' => 'Continue',
    ],

    'panel' => [
        'section' => '2FA',
        'method_app' => 'Authenticator app',
        'method_email' => '2FA code by e-mail',
        'not_enrolled' => 'Not set up yet',
        'confirmed_at' => 'Confirmed on :moment',
        'clear' => 'Clear 2FA',
        'clear_help' => 'This account sets up its 2FA again at its next sign-in. You cannot clear your own 2FA.',
        'clear_success' => 'The 2FA was cleared.',
        'clear_refused' => 'You cannot clear your own 2FA; ask another admin.',
        'clear_confirm' => 'Are you sure? This account has to set it up again.',
    ],
];
