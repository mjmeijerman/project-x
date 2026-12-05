<?php

declare(strict_types=1);

/*
 * The panel's own sentences, in English. Kept key-for-key with lang/nl/admin.php.
 */

return [
    'title' => 'Administrators',
    'invite' => 'New administrator',
    'since' => 'Administrator since',
    'invite_name' => 'Name',
    'invite_email' => 'Email address',
    'invite_submit' => 'Send invitation',
    'invite_sent' => 'The invitation has been sent.',
    'exists' => 'This administrator already exists.',
    'invitation' => [
        'subject' => 'Invitation to administer :brand',
        'salutation' => 'Hello :name,',
        'intro' => 'You have been invited to administer :brand. Choose a password and you can sign in right away.',
        'cta' => 'Choose your password',
        'expires' => 'This link works until :moment. After that you can ask for a new one.',
        'ignore' => 'Did not expect this? Then there is nothing to do: you can ignore this mail.',
        'signature' => 'Regards, :brand',
        'footer' => 'This mail was sent by :brand (:host).',
    ],
    'set' => [
        'title' => 'Choose a password',
        'explain' => 'Choose a password of at least 12 characters. After that you can sign in to the panel.',
        'password' => 'Password',
        'confirmation' => 'Once more',
        'submit' => 'Save password',
        'signed_in' => 'Your account is created. Then set up your 2FA.',
        'done' => 'Your password has been saved. You can sign in now.',
        'used' => 'This link has already been used or has expired. Ask for a new one.',
    ],
    'reset' => [
        'subject' => 'Reset your password for :brand',
        'salutation' => 'Hello :name,',
        'intro' => 'You asked for a new password for :brand. The button below lets you choose one.',
        'cta' => 'Choose a new password',
        'expires' => 'This link works until :moment. After that, just ask for a new one.',
        'ignore' => 'Did not ask for this? Then there is nothing to do: your password stays as it was.',
        'signature' => 'Regards, :brand',
        'footer' => 'This mail was sent by :brand (:host).',
        'title' => 'Forgotten password',
        'explain' => 'Enter your email address. If we know it, we will mail you a link to choose a new password.',
        'email' => 'Email address',
        'submit' => 'Send me a link',
        'sent' => 'If this address is known to us, an email has been sent.',
        'choose' => 'Choose a new password',
        'done' => 'Your password is changed. Other devices are signed out; sign in with your new password.',
        'problem' => 'This link has expired or was already used. Ask for a new one below.',
    ],
];
