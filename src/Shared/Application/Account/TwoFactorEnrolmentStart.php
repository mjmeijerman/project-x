<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Account;

use Vakproef\Shared\Domain\Account\PendingEnrolmentState;

/**
 * What "start enrolling" produced, so the controller does not have to know whether a
 * secret exists or a mail went out.
 */
final readonly class TwoFactorEnrolmentStart
{
    private function __construct(
        public PendingEnrolmentState $state,
        public ?string $secret,
        public ?string $uri,
        public bool $mailed,
    ) {}

    public static function forApp(string $secret, string $uri, PendingEnrolmentState $state): self
    {
        return new self($state, $secret, $uri, false);
    }

    public static function forEmail(bool $mailed, PendingEnrolmentState $state): self
    {
        return new self($state, null, null, $mailed);
    }
}
