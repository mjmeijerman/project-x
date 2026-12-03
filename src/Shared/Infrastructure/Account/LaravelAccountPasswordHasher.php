<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use Illuminate\Contracts\Hashing\Hasher;
use Vakproef\Shared\Application\Account\AccountPasswordHasher;

/**
 * The framework's hasher behind the port: the algorithm and its cost live in
 * config/hashing.php, where a deployment can raise them without touching a handler.
 */
final readonly class LaravelAccountPasswordHasher implements AccountPasswordHasher
{
    public function __construct(private Hasher $hasher) {}

    public function make(string $plain): string
    {
        return $this->hasher->make($plain);
    }
}
