<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Application\Command;

use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Id;

/**
 * Dispatched by the listener on OutboxRetryRequested, and by nothing else.
 */
final readonly class RetryOutboxMessage implements Command
{
    public function __construct(public Id $messageEventId) {}

    public function commandName(): string
    {
        return 'enrollment.retry_outbox_message';
    }
}
