<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Command;

use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Account\AccountTokens;
use Vakproef\Shared\Domain\Account\AdminAccounts;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\AdminPasswordSet;
use Vakproef\Shared\Domain\Exception\AccountNotFound;
use Vakproef\Shared\Domain\Id;

/**
 * One transaction: the new hash, the end of every outstanding link for that address and
 * the fact that says so. A password that is set invalidates the link somebody else may
 * still be holding, in the same commit - otherwise a forwarded mail stays a way in.
 */
final readonly class SetAdminPasswordHandler implements CommandHandler
{
    public function __construct(
        private AdminAccounts $admins,
        private AccountTokens $tokens,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof SetAdminPassword) {
            throw UnexpectedCommand::for(SetAdminPassword::class, $command::class);
        }

        /** @var AdminPasswordSet $event */
        $event = $this->transactions->transactional(function () use ($command): AdminPasswordSet {
            $admin = $this->admins->byId($command->adminId);

            if ($admin === null) {
                throw AccountNotFound::forAudience('admin', $command->adminId);
            }

            $this->admins->setPassword($admin->id, $command->passwordHash);
            $this->tokens->revokeAllFor(Audience::Admin, $admin->email, $command->at);

            $event = new AdminPasswordSet(Id::generate(), $command->at, $command->adminId);
            $this->outbox->record($event);

            return $event;
        });

        $this->events->dispatch($event);
    }
}
