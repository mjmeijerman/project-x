<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure;

use Credentia\Shared\Application\TransactionManager;
use Illuminate\Database\DatabaseManager;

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
