<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure;

use Credentia\Shared\Application\ChainGuard;
use Credentia\Shared\Application\CommandBus;
use Credentia\Shared\Application\CommandHandler;
use Credentia\Shared\Application\CorrelationContext;
use Credentia\Shared\Application\Exception\UnknownCommand;
use Credentia\Shared\Domain\Command\Command;
use Illuminate\Contracts\Container\Container;
use Psr\Log\LoggerInterface;

/**
 * The only way to run a command, and only ever reached from an event listener.
 *
 * A command counts as one depth step, so "event -> command -> same event" hits
 * the guard instead of recursing.
 */
final readonly class IlluminateCommandBus implements CommandBus
{
    public function __construct(
        private Container $container,
        private CommandHandlerRegistry $registry,
        private ChainGuard $guard,
        private CorrelationContext $correlation,
        private LoggerInterface $log,
    ) {}

    public function dispatch(Command $command): void
    {
        $handler = $this->container->make($this->registry->handlerFor($command));

        if (! $handler instanceof CommandHandler) {
            throw UnknownCommand::becauseNoHandlerIsRegistered($command::class);
        }

        $this->guard->enter();

        try {
            $this->log->info('command dispatched', [
                'command' => $command->commandName(),
                'command_class' => $command::class,
                'correlation_id' => $this->correlation->current()->toString(),
                'depth' => $this->guard->depth(),
            ]);

            $handler->handle($command);
        } finally {
            $this->guard->leave();
        }
    }
}
