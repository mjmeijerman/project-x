<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Query;

use Vakproef\Trainee\Domain\InvitationToken;

/**
 * Reads are queries: the page asks this and renders the answer, with no event involved.
 */
interface FindInvitation
{
    public function byToken(InvitationToken $token): ?InvitationView;
}
