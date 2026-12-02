<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure\Persistence;

use Vakproef\Certification\Application\EventLedger;
use Vakproef\Shared\Domain\Id;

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
