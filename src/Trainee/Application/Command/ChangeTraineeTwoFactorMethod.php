<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Command\Command;

/**
 * Switching from the method the account has to the other one, with the new secret (or
 * the mailed code) already confirmed.
 *
 * A separate command from enrolment on purpose: this one ends the previous factor, and
 * the caller may only reach it after the current method's code was checked.
 */
final readonly class ChangeTraineeTwoFactorMethod implements Command
{
    /**
     * @param  list<string>  $recoveryCodeHashes
     */
    public function __construct(
        public string $traineeId,
        public TwoFactorMethod $method,
        public ?string $secret,
        public \DateTimeImmutable $confirmedAt,
        public array $recoveryCodeHashes,
        public \DateTimeImmutable $at,
    ) {}

    public function commandName(): string
    {
        return 'trainee.change_two_factor_method';
    }
}
