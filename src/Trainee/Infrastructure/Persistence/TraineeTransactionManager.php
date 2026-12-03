<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Persistence;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Vakproef\Shared\Application\TransactionManager;

/**
 * One transaction on the trainee connection: the account row and its outbox messages
 * commit together or not at all.
 */
final readonly class TraineeTransactionManager implements TransactionManager
{
    public function __construct(private DatabaseManager $databases) {}

    public function transactional(callable $work): mixed
    {
        /** @var Connection $connection */
        $connection = $this->databases->connection('trainee');

        return $connection->transaction(static fn (): mixed => $work());
    }
}
