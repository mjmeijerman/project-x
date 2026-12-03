<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

final class InvalidPassMark extends \RuntimeException implements DomainRuleViolation
{
    public static function because(int $percent): self
    {
        return new self(sprintf('A pass mark is a whole percentage from 1 to 100; %d is not.', $percent));
    }

    public function errorCode(): string
    {
        return 'invalid_pass_mark';
    }
}
