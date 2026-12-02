<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Persistence;

use Credentia\Shared\Application\TransactionManager;
use Illuminate\Database\DatabaseManager;

/**
 * The transaction of a certification command, on the certification connection.
 *
 * A context never opens a transaction on another context's connection (ADR-0003).
 */
final readonly class CertificationTransactionManager implements TransactionManager
{
    public function __construct(private DatabaseManager $database) {}

    public function transactional(callable $work): mixed
    {
        return $this->database->connection('certification')->transaction(\Closure::fromCallable($work));
    }
}
