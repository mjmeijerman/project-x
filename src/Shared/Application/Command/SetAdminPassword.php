<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Command;

use Vakproef\Shared\Domain\Command\Command;

/**
 * The one write behind a set-password link or a password reset: a hash, for one admin.
 */
final readonly class SetAdminPassword implements Command
{
    public function __construct(
        public string $adminId,
        public string $passwordHash,
        public \DateTimeImmutable $at,
    ) {}

    public function commandName(): string
    {
        return 'admin.set_admin_password';
    }
}
