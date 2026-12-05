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

    /**
     * Three attempts, because two commands may land on the same row at the same moment.
     *
     * InnoDB answers that with a deadlock rather than a duplicate key when both sides are
     * inserting into the same unique index (PW-01): the loser's transaction is rolled back
     * whole and nothing was committed, so running it again is neither a retry of somebody
     * else's work nor a second write - it is the same command, decided once. Without this
     * the caller of a racing command got the database's error instead of the domain's
     * answer. Once a duplicate key is what comes back, the command answers with its rule.
     */
    public function transactional(callable $work): mixed
    {
        return $this->database->connection('enrollment')->transaction(\Closure::fromCallable($work), 3);
    }
}
