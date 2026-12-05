<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Trainee\Application\PasswordHasher;
use Vakproef\Trainee\Domain\Exception\InvitationNotFound;
use Vakproef\Trainee\Domain\TraineeRepository;

/**
 * The one write that turns a link into an account.
 *
 * The password is hashed before the aggregate sees it: the domain compares and stores a
 * hash and never holds the word the person typed. Every refusal (expired, already used,
 * unknown token) comes from the aggregate, so this handler has no rule of its own.
 */
final readonly class AcceptInvitationHandler implements CommandHandler
{
    public function __construct(
        private TraineeRepository $trainees,
        private PasswordHasher $hasher,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof AcceptInvitation) {
            throw UnexpectedCommand::for(AcceptInvitation::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            // Locked, not merely read: the redeem is one transaction, so the caller who
            // arrives second waits for the first and then sees an account that is already
            // active - a refusal it can answer with a code, instead of MariaDB's 1020
            // ("record has changed since last read") arriving as a 500 (PW-17).
            $trainee = $this->trainees->byTokenForUpdate($command->token->hash());

            if ($trainee === null) {
                throw InvitationNotFound::forToken($command->token->hash());
            }

            $trainee->accept($command->token, $this->hasher->hash($command->password), $command->acceptedAt);

            $this->trainees->save($trainee);

            $events = $trainee->pullEvents();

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
