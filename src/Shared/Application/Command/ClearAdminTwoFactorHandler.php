<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Command;

use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\SessionTerminator;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\AdminTwoFactorCleared;
use Vakproef\Shared\Domain\Exception\AccountNotFound;
use Vakproef\Shared\Domain\Exception\CannotClearOwnTwoFactor;
use Vakproef\Shared\Domain\Id;

/**
 * One transaction: the factor off the row and the fact that names who took it.
 *
 * The account's open panel sessions end with it, through the same SessionTerminator
 * port account removal already uses: a factor cleared because a phone was stolen must
 * not leave the thief's browser signed in on a session that passed the step with the
 * old factor.
 */
final readonly class ClearAdminTwoFactorHandler implements CommandHandler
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
        if (! $command instanceof ClearAdminTwoFactor) {
            throw UnexpectedCommand::for(ClearAdminTwoFactor::class, $command::class);
        }

        /** @var AdminTwoFactorCleared $event */
        $event = $this->transactions->transactional(function () use ($command): AdminTwoFactorCleared {
            if ($this->factors->addressOf(Audience::Admin, $command->adminId) === null) {
                throw AccountNotFound::forAudience('admin', $command->adminId);
            }

            if ($command->actorId === $command->adminId) {
                throw CannotClearOwnTwoFactor::create();
            }

            $this->factors->clear(Audience::Admin, $command->adminId);

            $event = new AdminTwoFactorCleared(Id::generate(), $command->at, $command->adminId, $command->actorId, $command->reason);
            $this->outbox->record($event);

            return $event;
        });

        $this->sessions->terminate(Audience::Admin, $command->adminId);

        $this->events->dispatch($event);
    }
}
