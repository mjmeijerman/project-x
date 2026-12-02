<?php

declare(strict_types=1);

namespace Credentia\Shared\Application\Exception;

final class UnexpectedCommand extends \LogicException
{
    public static function for(string $expected, string $received): self
    {
        return new self(sprintf('This handler only handles %s, %s was dispatched.', $expected, $received));
    }
}
