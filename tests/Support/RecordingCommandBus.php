<?php

declare(strict_types=1);

namespace Tests\Support;

use Credentia\Shared\Application\CommandBus;
use Credentia\Shared\Domain\Command\Command;

/**
 * Wraps the real bus so a test can prove one command was dispatched, without
 * replacing the chain it runs.
 */
final class RecordingCommandBus implements CommandBus
{
    /** @var list<Command> */
    public array $dispatched = [];

    public function __construct(private readonly CommandBus $inner) {}

    public function dispatch(Command $command): void
    {
        $this->dispatched[] = $command;
        $this->inner->dispatch($command);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(static fn (Command $command): string => $command::class, $this->dispatched);
    }
}
