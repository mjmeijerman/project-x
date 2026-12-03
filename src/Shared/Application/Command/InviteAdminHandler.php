<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Command;

use Vakproef\Shared\Application\Account\AccountPasswordHasher;
use Vakproef\Shared\Application\Account\AdminInvitationMailer;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Account\AccountToken;
use Vakproef\Shared\Domain\Account\AccountTokens;
use Vakproef\Shared\Domain\Account\AdminAccounts;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\AdminInvited;
use Vakproef\Shared\Domain\Exception\AdminEmailAlreadyInUse;
use Vakproef\Shared\Domain\Id;

/**
 * Creates the account and mails the link, in that order, and commits once.
 *
 * The row is created with a hash of forty random characters that is then thrown away:
 * the account cannot sign in until the person holding the link sets a password, and
 * there is no "temporary password" anywhere for anybody to read.
 */
final readonly class InviteAdminHandler implements CommandHandler
{
    public function __construct(
        private AdminAccounts $admins,
        private AccountTokens $tokens,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private AdminInvitationMailer $mailer,
        private AccountPasswordHasher $hasher,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof InviteAdmin) {
            throw UnexpectedCommand::for(InviteAdmin::class, $command::class);
        }

        /** @var array{0: AccountToken|null, 1: \DateTimeImmutable, 2: AdminInvited|null} $result */
        $result = $this->transactions->transactional(function () use ($command): array {
            // A re-dispatched intent (a double click, a retried command) finds the
            // account it already made and mails nothing again.
            if ($this->admins->byId($command->adminId) !== null) {
                return [null, $command->requestedAt, null];
            }

            if ($this->admins->byEmail($command->email) !== null) {
                throw AdminEmailAlreadyInUse::for($command->email);
            }

            $id = $this->admins->create(
                $command->name,
                $command->email,
                // Forty random bytes nobody keeps: the account cannot sign in
                // until the person holding the link chooses a password.
                $this->hasher->make(bin2hex(random_bytes(40))),
            );

            $token = AccountToken::mint();
            $this->tokens->issue(Audience::Admin, $command->email, $token, $command->requestedAt);

            $expiresAt = AccountToken::expiryFrom($command->requestedAt);

            $event = new AdminInvited(
                Id::generate(),
                $command->requestedAt,
                $id,
                $command->name,
                $command->email,
                $expiresAt,
            );

            $this->outbox->record($event);

            return [$token, $expiresAt, $event];
        });

        [$token, $expiresAt, $event] = $result;

        if ($event !== null) {
            $this->events->dispatch($event);
        }

        if ($token !== null) {
            $this->mailer->send($command->name, $command->email, $token, $expiresAt);
        }
    }
}
