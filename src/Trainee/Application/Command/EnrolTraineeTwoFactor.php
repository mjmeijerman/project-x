<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Command\Command;

/**
 * The one write behind "choose your second factor": the method, the secret (app only),
 * the moment it was confirmed and the ten recovery-code hashes.
 *
 * One command, whether the account is enrolling for the first time or enrolling again
 * because its factor was cleared; the row does not care which. The switch to another
 * method is a different command, because it also ends the previous factor.
 */
final readonly class EnrolTraineeTwoFactor implements Command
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
        return 'trainee.enrol_two_factor';
    }
}
