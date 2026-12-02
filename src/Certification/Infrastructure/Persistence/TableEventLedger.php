<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Persistence;

use Credentia\Certification\Application\EventLedger;
use Credentia\Shared\Domain\Id;

/**
 * The dedupe table, written with insertOrIgnore: the primary key is the decision.
 */
final readonly class TableEventLedger implements EventLedger
{
    public function claim(Id $eventId, \DateTimeImmutable $claimedAt): bool
    {
        $fresh = ProcessedEventRecord::query()->insertOrIgnore([
            'event_id' => $eventId->toString(),
            'processed_at' => $claimedAt->format('Y-m-d H:i:s'),
        ]);

        return $fresh === 1;
    }
}
