<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Mail;

use Illuminate\Contracts\Hashing\Hasher;
use Vakproef\Trainee\Application\PasswordHasher;

/**
 * The framework's hasher, which is the same one the login guard verifies with.
 */
final readonly class LaravelPasswordHasher implements PasswordHasher
{
    public function __construct(private Hasher $hasher) {}

    public function hash(string $plain): string
    {
        return $this->hasher->make($plain);
    }
}
