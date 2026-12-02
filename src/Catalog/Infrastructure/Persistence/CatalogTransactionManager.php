<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Persistence;

use Credentia\Shared\Application\TransactionManager;
use Illuminate\Database\DatabaseManager;

/**
 * The transaction of a catalog command, on the catalog connection.
 *
 * A context never opens a transaction on another context's connection: the two
 * schemas are not guaranteed to be on the same server, and a chain is never one
 * transaction (ADR-0003).
 */
final readonly class CatalogTransactionManager implements TransactionManager
{
    public function __construct(private DatabaseManager $database) {}

    public function transactional(callable $work): mixed
    {
        return $this->database->connection('catalog')->transaction(\Closure::fromCallable($work));
    }
}
