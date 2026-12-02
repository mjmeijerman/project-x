<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure;

use Illuminate\Database\DatabaseManager;
use Vakproef\Shared\Application\TransactionManager;

/**
 * Runs one command in one transaction on the connection that owns its aggregate.
 */
final readonly class IlluminateTransactionManager implements TransactionManager
{
    public function __construct(private DatabaseManager $database) {}

    public function transactional(callable $work): mixed
    {
        return $this->database->connection('enrollment')->transaction(\Closure::fromCallable($work));
    }
}
