<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Exception\AccountNotFound;
use Vakproef\Shared\Domain\Exception\TwoFactorNotEnrolled;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorMethodChanged;

/**
 * One transaction: the new method on the row (which overwrites the old secret) and the
 * fact that names it.
 *
 * It refuses an account that has no factor to switch away from. A switch that quietly
 * became an enrolment would let a call to this command skip the sentence an enrol has
 * ("kies je tweede factor"), and it would also skip the check that the caller knows the
 * current code, which is the whole point of switching.
 */
final readonly class ChangeTraineeTwoFactorMethodHandler implements CommandHandler
{
    public function __construct(
        private TwoFactorAccounts $factors,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof ChangeTraineeTwoFactorMethod) {
            throw UnexpectedCommand::for(ChangeTraineeTwoFactorMethod::class, $command::class);
        }

        /** @var TraineeTwoFactorMethodChanged $event */
        $event = $this->transactions->transactional(function () use ($command): TraineeTwoFactorMethodChanged {
            if ($this->factors->addressOf(Audience::Trainee, $command->traineeId) === null) {
                throw AccountNotFound::forAudience('trainee', $command->traineeId);
            }

            if ($this->factors->state(Audience::Trainee, $command->traineeId) === null) {
                throw TwoFactorNotEnrolled::forAccount($command->traineeId);
            }

            $this->factors->enrol(
                Audience::Trainee,
                $command->traineeId,
                $command->method,
                $command->secret,
                $command->confirmedAt,
                $command->recoveryCodeHashes,
            );

            $event = new TraineeTwoFactorMethodChanged(Id::generate(), $command->at, $command->traineeId, $command->method, $command->confirmedAt);
            $this->outbox->record($event);

            return $event;
        });

        $this->events->dispatch($event);
    }
}
