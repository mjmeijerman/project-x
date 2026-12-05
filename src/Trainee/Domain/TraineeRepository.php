<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain;

use Vakproef\Shared\Domain\Id;

/**
 * Stores and restores the trainee aggregate, next to the aggregate it stores.
 *
 * `byToken()` is how a link finds its account: the caller hands over the hash, never
 * the secret, so a route parameter cannot reach the database as plaintext.
 */
interface TraineeRepository
{
    public function get(Id $traineeId): ?Trainee;

    public function byEmail(Email $email): ?Trainee;

    public function byToken(string $tokenHash): ?Trainee;

    /**
     * The same lookup, holding the row until the surrounding transaction ends.
     *
     * Two people clicking one link in the same second is not a thought experiment: the
     * second caller has to *wait* for the first to commit and then read the state that
     * resulted. Without the lock both read "invited", both write, and MariaDB surfaces
     * "record has changed since last read" as a 500 on a link that simply had two
     * clickers (PW-17).
     */
    public function byTokenForUpdate(string $tokenHash): ?Trainee;

    public function save(Trainee $trainee): void;

    /**
     * Removes the row outright, for an account nothing outside it names any more.
     */
    public function delete(Id $traineeId): void;
}
