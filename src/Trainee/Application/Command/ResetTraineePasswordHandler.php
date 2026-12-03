<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Exception\AccountNotFound;
use Vakproef\Trainee\Domain\TraineeRepository;

/**
 * One transaction: the new hash and the fact that says so.
 *
 * The aggregate owns the rule (a blank hash is refused there), so this handler loads,
 * hands over and saves, like every other trainee command.
 */
final readonly class ResetTraineePasswordHandler implements CommandHandler
{
    public function __construct(
        private TraineeRepository $trainees,
        private TransactionManager $transactions,
        private Outbox $outbox,
        private EventDispatcher $events,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof ResetTraineePassword) {
            throw UnexpectedCommand::for(ResetTraineePassword::class, $command::class);
        }

        $trainee = $this->trainees->get($command->traineeId);

        if ($trainee === null) {
            throw AccountNotFound::forAudience('trainee', $command->traineeId->toString());
        }

        $events = $this->transactions->transactional(function () use ($trainee, $command): array {
            $trainee->resetPassword($command->passwordHash, $command->at);
            $this->trainees->save($trainee);

            $recorded = $trainee->pullEvents();

            foreach ($recorded as $event) {
                $this->outbox->record($event);
            }

            return $recorded;
        });

        foreach ($events as $event) {
            $this->events->dispatch($event);
        }
    }
}
