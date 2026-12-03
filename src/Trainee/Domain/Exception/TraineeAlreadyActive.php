<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Trainee\Domain\Email;

final class TraineeAlreadyActive extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Email $email): self
    {
        return new self(sprintf('%s already has an account.', $email->toString()));
    }

    public function errorCode(): string
    {
        return 'trainee_already_active';
    }
}
