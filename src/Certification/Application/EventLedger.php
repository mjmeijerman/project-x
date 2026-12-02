<?php

declare(strict_types=1);

namespace Credentia\Certification\Application;

use Credentia\Shared\Domain\Id;

/**
 * Remembers which events this context already acted on.
 *
 * Claiming happens inside the transaction that writes the certificate, so a failed
 * write leaves the event unclaimed and the relay can retry it.
 */
interface EventLedger
{
    /**
     * @return bool true when this is the first time, false for a re-delivery
     */
    public function claim(Id $eventId, \DateTimeImmutable $claimedAt): bool;
}
