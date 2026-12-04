<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Account;

/**
 * One sentence and six digits, to one address.
 *
 * A port, so the code path tests against Mail::fake() instead of a mailbox, and so the
 * application service that issues a code never names a mailable. The implementation is
 * the only place that knows an instance has a brand and a host.
 */
interface TwoFactorCodeMailer
{
    public function send(string $email, string $code, int $minutes): void;
}
