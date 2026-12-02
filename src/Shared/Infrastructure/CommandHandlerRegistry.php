<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure;

use Credentia\Shared\Application\CommandHandler;
use Credentia\Shared\Application\Exception\UnknownCommand;
use Credentia\Shared\Domain\Command\Command;

/**
 * Command class -> handler class, registered per bounded context in its own
 * service provider. Nothing resolves a handler by naming convention.
 */
final class CommandHandlerRegistry
{
    /** @var array<class-string<Command>, class-string<CommandHandler>> */
    private array $handlers = [];

    /**
     * @param  class-string<Command>  $command
     * @param  class-string<CommandHandler>  $handler
     */
    public function register(string $command, string $handler): void
    {
        $this->handlers[$command] = $handler;
    }

    /**
     * @return class-string<CommandHandler>
     */
    public function handlerFor(Command $command): string
    {
        return $this->handlers[$command::class]
            ?? throw UnknownCommand::becauseNoHandlerIsRegistered($command::class);
    }

    /**
     * @return array<class-string<Command>, class-string<CommandHandler>>
     */
    public function handlers(): array
    {
        return $this->handlers;
    }
}
