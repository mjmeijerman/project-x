<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application;

use Vakproef\Trainee\Domain\InvitationToken;
use Vakproef\Trainee\Domain\Trainee;

/**
 * Port: the one mail this context sends.
 *
 * It takes the token, so the secret is in memory for exactly as long as it takes to
 * render one message. A password is never part of this: the trainee chooses it, the
 * mail only asks them to.
 */
interface InvitationMailer
{
    /**
     * A first invitation: a link that makes the account usable.
     */
    public function send(Trainee $trainee, InvitationToken $token): void;

    /**
     * A course for somebody who can already sign in.
     *
     * No link and no token, because there is nothing to set up: a mail with a password
     * link for an account that already has a password teaches a stranger to expect
     * password links. It says what changed and where to find it.
     */
    public function sendSeatNotice(Trainee $trainee): void;
}
