<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Account;

/**
 * What happened when the challenge page asked for a mailed code.
 *
 * Four answers, because the page says something different for each: a code left in a
 * mailbox, one that was already standing (nothing was sent, and the lede is still true),
 * a send limit that refused, and an account that does not sign in by mail at all. A bool
 * would fold "nothing to do" into "we could not do it", and the page would either lie or
 * stay silent about a person who is waiting for a mail that will not come.
 */
enum CodeMailResult
{
    case Sent;

    case Standing;

    case Limited;

    case NotByMail;

    case Failed;

    public function mailed(): bool
    {
        return $this === self::Sent;
    }

    /**
     * Whether the page has to warn: the account signs in by mail and no mail left, so a
     * code is only in the mailbox if an earlier one is still standing.
     */
    public function warns(): bool
    {
        return $this === self::Limited || $this === self::Failed;
    }
}
