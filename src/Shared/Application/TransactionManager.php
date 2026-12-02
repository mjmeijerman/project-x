<?php

declare(strict_types=1);

namespace Credentia\Shared\Application;

/**
 * The transaction boundary of one command.
 *
 * A chain is never one transaction: each command owns its own, so a failing step
 * rolls back only itself.
 */
interface TransactionManager
{
    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function transactional(callable $work): mixed;
}
