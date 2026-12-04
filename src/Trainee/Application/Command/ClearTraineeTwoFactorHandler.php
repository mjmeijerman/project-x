<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\SessionTerminator;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Exception\AccountNotFound;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorCleared;

/**
 * One transaction: the factor off the row and the fact that names why it went.
 *
 * Two callers, one write: an admin taking a trainee's factor away in the panel, and the
 * trainee spending a recovery code on their own account. There is no self-clear refusal
 * here, and that asymmetry with the admin handler is the point: an admin's factor is the
 * last path into the instance, a trainee's is a step in front of their own courses.
 *
 * The trainee's open learner sessions end with the factor, through the same
 * SessionTerminator port: a factor cleared because a phone was stolen must not leave the
 * thief's browser signed in on a session that passed the step with the old factor.
 */
final readonly class ClearTraineeTwoFactorHandler implements CommandHandler
{
    public function __construct(
        private TwoFactorAccounts $factors,
        private SessionTerminator $sessions,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof ClearTraineeTwoFactor) {
            throw UnexpectedCommand::for(ClearTraineeTwoFactor::class, $command::class);
        }

        /** @var TraineeTwoFactorCleared $event */
        $event = $this->transactions->transactional(function () use ($command): TraineeTwoFactorCleared {
            if ($this->factors->addressOf(Audience::Trainee, $command->traineeId) === null) {
                throw AccountNotFound::forAudience('trainee', $command->traineeId);
            }

            $this->factors->clear(Audience::Trainee, $command->traineeId);

            $event = new TraineeTwoFactorCleared(Id::generate(), $command->at, $command->traineeId, $command->actorId, $command->reason);
            $this->outbox->record($event);

            return $event;
        });

        $this->sessions->terminate(Audience::Trainee, $command->traineeId);

        $this->events->dispatch($event);
    }
}
