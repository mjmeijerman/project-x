<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Appearance;

use Illuminate\Database\DatabaseManager;
use Vakproef\Shared\Application\TransactionManager;

/**
 * The transaction of a shared-layer command, on the shared connection: the appearance
 * row and the shared outbox have to commit or roll back together.
 */
final readonly class SharedTransactionManager implements TransactionManager
{
    public function __construct(private DatabaseManager $database) {}

    public function transactional(callable $work): mixed
    {
        return $this->database->connection('shared')->transaction(\Closure::fromCallable($work));
    }
}
