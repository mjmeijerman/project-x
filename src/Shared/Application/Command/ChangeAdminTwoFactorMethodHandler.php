<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Command;

use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\AdminTwoFactorMethodChanged;
use Vakproef\Shared\Domain\Exception\AccountNotFound;
use Vakproef\Shared\Domain\Exception\TwoFactorNotEnrolled;
use Vakproef\Shared\Domain\Id;

/**
 * One transaction: the new method on the row (which overwrites the old secret) and the
 * fact that names it.
 *
 * It refuses an account that has no factor to switch away from. A switch that quietly
 * became an enrolment would let a call to this command skip the sentence an enrol has
 * ("kies je tweede factor"), and it would also skip the check that the caller knows the
 * current code, which is the whole point of switching.
 */
final readonly class ChangeAdminTwoFactorMethodHandler implements CommandHandler
{
    public function __construct(
        private TwoFactorAccounts $factors,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof ChangeAdminTwoFactorMethod) {
            throw UnexpectedCommand::for(ChangeAdminTwoFactorMethod::class, $command::class);
        }

        /** @var AdminTwoFactorMethodChanged $event */
        $event = $this->transactions->transactional(function () use ($command): AdminTwoFactorMethodChanged {
            if ($this->factors->addressOf(Audience::Admin, $command->adminId) === null) {
                throw AccountNotFound::forAudience('admin', $command->adminId);
            }

            if ($this->factors->state(Audience::Admin, $command->adminId) === null) {
                throw TwoFactorNotEnrolled::forAccount($command->adminId);
            }

            $this->factors->enrol(
                Audience::Admin,
                $command->adminId,
                $command->method,
                $command->secret,
                $command->confirmedAt,
                $command->recoveryCodeHashes,
            );

            $event = new AdminTwoFactorMethodChanged(Id::generate(), $command->at, $command->adminId, $command->method, $command->confirmedAt);
            $this->outbox->record($event);

            return $event;
        });

        $this->events->dispatch($event);
    }
}
