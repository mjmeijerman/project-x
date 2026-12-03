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
    public function send(Trainee $trainee, InvitationToken $token): void;
}
