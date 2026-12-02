<?php

declare(strict_types=1);

namespace Credentia\Shared\Application\Command;

use Credentia\Shared\Application\CommandHandler;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Application\Exception\UnexpectedCommand;
use Credentia\Shared\Application\Outbox;
use Credentia\Shared\Application\TransactionManager;
use Credentia\Shared\Domain\Appearance\Appearance;
use Credentia\Shared\Domain\Appearance\AppearanceRepository;
use Credentia\Shared\Domain\Clock;
use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Event\DomainEvent;

/**
 * Saves the appearance of this instance; the row and its fact event share one
 * transaction on the shared connection.
 *
 * All-or-nothing: a save that fails after the row is written leaves no outbox
 * message, so no consumer ever hears about a look the instance does not have.
 */
final readonly class ApplyAppearanceHandler implements CommandHandler
{
    public function __construct(
        private AppearanceRepository $appearances,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof ApplyAppearance) {
            throw UnexpectedCommand::for(ApplyAppearance::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $stored = $this->appearances->load($command->instance);

            $appearance = $stored ?? Appearance::apply($command->instance, $command->tokens, $this->clock->now());
            $appearance->changeTo($command->tokens, $this->clock->now());

            $this->appearances->save($appearance);

            $events = $appearance->pullEvents();

            foreach ($events as $event) {
                $this->outbox->record($event);
            }

            return $events;
        });

        foreach ($events as $event) {
            $this->events->dispatch($event);
        }
    }
}
