<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure;

use Illuminate\Contracts\Container\Container;
use Psr\Log\LoggerInterface;
use Vakproef\Shared\Application\ChainGuard;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\CorrelationContext;
use Vakproef\Shared\Application\Exception\UnknownCommand;
use Vakproef\Shared\Domain\Command\Command;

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
