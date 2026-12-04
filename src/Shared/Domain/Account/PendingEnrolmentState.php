<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * An enrolment that has been started and not confirmed: the secret the QR code shows,
 * or the fact that a mailed code is on its way.
 *
 * It has to sit somewhere for the minute between "here is your secret" and "type the
 * code your app now shows", and the session is the wrong place: the specification
 * keeps a session to the pending account id, and a TOTP secret is exactly the kind of
 * thing that does not belong in a cookie store. So it is a cache entry with a TTL, and
 * confirming it deletes it.
 */
final readonly class PendingEnrolmentState
{
    public function __construct(
        public TwoFactorMethod $method,
        public ?string $secret,
        public \DateTimeImmutable $expiresAt,
    ) {}
}
