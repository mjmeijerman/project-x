<?php

declare(strict_types=1);

namespace Credentia\Shared\Application\Exception;

final class UnknownCommand extends \LogicException
{
    public static function becauseNoHandlerIsRegistered(string $command): self
    {
        return new self(sprintf('No command handler is registered for %s.', $command));
    }
}
