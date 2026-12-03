<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

final class InvalidTraineeName extends \InvalidArgumentException implements DomainRuleViolation
{
    public static function becauseItIsTooShort(string $name): self
    {
        return new self(sprintf('"%s" is too short to be a name.', $name));
    }

    public static function becauseItIsTooLong(string $name): self
    {
        return new self(sprintf('A name of %d characters is too long.', mb_strlen($name)));
    }

    public function errorCode(): string
    {
        return 'invalid_trainee_name';
    }
}
