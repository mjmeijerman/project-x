<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Outbox;

/**
 * Why one message did not publish, in the two things a person needs: the reason the
 * listener gave, and the code every other refusal in this instance is named by.
 */
final readonly class OutboxFailure
{
    public function __construct(
        public string $reason,
        public string $code,
    ) {}
}
