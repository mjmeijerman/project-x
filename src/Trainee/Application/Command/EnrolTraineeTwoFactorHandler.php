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
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorEnrolled;

/**
 * One transaction: the factor on the row and the fact that says so.
 *
 * The account has to exist - the panel can be mid-deploy, and an event addressed to a
 * row somebody deleted is a crash in a listener instead of a refusal - and the fact
 * carries the method and the moment, never the secret.
 */
final readonly class EnrolTraineeTwoFactorHandler implements CommandHandler
{
    public function __construct(
        private TwoFactorAccounts $factors,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof EnrolTraineeTwoFactor) {
            throw UnexpectedCommand::for(EnrolTraineeTwoFactor::class, $command::class);
        }

        /** @var TraineeTwoFactorEnrolled $event */
        $event = $this->transactions->transactional(function () use ($command): TraineeTwoFactorEnrolled {
            if ($this->factors->addressOf(Audience::Trainee, $command->traineeId) === null) {
                throw AccountNotFound::forAudience('trainee', $command->traineeId);
            }

            $this->factors->enrol(
                Audience::Trainee,
                $command->traineeId,
                $command->method,
                $command->secret,
                $command->confirmedAt,
                $command->recoveryCodeHashes,
            );

            $event = new TraineeTwoFactorEnrolled(Id::generate(), $command->at, $command->traineeId, $command->method, $command->confirmedAt);
            $this->outbox->record($event);

            return $event;
        });

        $this->events->dispatch($event);
    }
}
