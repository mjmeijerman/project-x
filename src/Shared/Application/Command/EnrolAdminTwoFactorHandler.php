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
use Vakproef\Shared\Domain\Event\AdminTwoFactorEnrolled;
use Vakproef\Shared\Domain\Exception\AccountNotFound;
use Vakproef\Shared\Domain\Id;

/**
 * One transaction: the factor on the row and the fact that says so.
 *
 * The account has to exist - the panel can be mid-deploy, and an event addressed to a
 * row somebody deleted is a crash in a listener instead of a refusal - and the fact
 * carries the method and the moment, never the secret.
 */
final readonly class EnrolAdminTwoFactorHandler implements CommandHandler
{
    public function __construct(
        private TwoFactorAccounts $factors,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof EnrolAdminTwoFactor) {
            throw UnexpectedCommand::for(EnrolAdminTwoFactor::class, $command::class);
        }

        /** @var AdminTwoFactorEnrolled $event */
        $event = $this->transactions->transactional(function () use ($command): AdminTwoFactorEnrolled {
            if ($this->factors->addressOf(Audience::Admin, $command->adminId) === null) {
                throw AccountNotFound::forAudience('admin', $command->adminId);
            }

            $this->factors->enrol(
                Audience::Admin,
                $command->adminId,
                $command->method,
                $command->secret,
                $command->confirmedAt,
                $command->recoveryCodeHashes,
            );

            $event = new AdminTwoFactorEnrolled(Id::generate(), $command->at, $command->adminId, $command->method, $command->confirmedAt);
            $this->outbox->record($event);

            return $event;
        });

        $this->events->dispatch($event);
    }
}
