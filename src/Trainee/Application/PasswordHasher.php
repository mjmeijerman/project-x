<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application;

/**
 * Port: turns the password the trainee typed into the hash that is stored.
 *
 * The application layer never hashes anything itself: the one implementation asks the
 * framework's hasher, which is the same one the login guard verifies with. Two hash
 * algorithms would be two truths about one password.
 */
interface PasswordHasher
{
    public function hash(string $plain): string;
}
