<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Command;

use Vakproef\Shared\Application\Account\AccountPasswordHasher;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Application\Translation\TranslatesMessages;
use Vakproef\Shared\Domain\Account\AdminAccounts;
use Vakproef\Shared\Domain\Account\ApiTokens;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\SessionTerminator;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Exception\AccountNotFound;
use Vakproef\Shared\Domain\Exception\LastAdminRefused;

/**
 * Revoke or delete, in one transaction, then end the sessions outside it.
 *
 * Inside the transaction: the row, the aggregate's decisions, and the one fact that
 * records what happened. Outside it: the session store, which is not a database this
 * context owns, and the in-process dispatch of the fact.
 *
 * The last-admin count is taken with the rows locked, in this transaction, so two admins
 * removing each other at the same moment cannot both commit: the second one waits, reads
 * one active admin left, and is refused.
 *
 * A delete that nothing outside the account points at removes the row. Anything else
 * leaves a tombstone: the id stays, the name becomes a placeholder and the address
 * becomes one nobody owns, which is what frees the address for a new invitation.
 */
final readonly class RemoveAdminAccountHandler implements CommandHandler
{
    public function __construct(
        private AdminAccounts $admins,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private SessionTerminator $sessions,
        private ApiTokens $tokens,
        private AccountPasswordHasher $hasher,
        private TranslatesMessages $messages,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof RemoveAdminAccount) {
            throw UnexpectedCommand::for(RemoveAdminAccount::class, $command::class);
        }

        /** @var DomainEvent|null $fact */
        $fact = $this->transactions->transactional(function () use ($command): ?DomainEvent {
            $admin = $this->admins->find($command->adminId);

            if ($admin === null) {
                throw AccountNotFound::forAudience('admin', $command->adminId);
            }

            // Asking twice is one fact, not two: a second click finds a tombstone.
            if ($admin->isDeleted()) {
                return null;
            }

            $admin->assertCanBeRemovedBy($command->requestedBy);

            if ($admin->isActive() && $this->admins->activeCountExcept($admin->id()) < 1) {
                throw LastAdminRefused::becauseThereIsNoOther();
            }

            if ($command->removal->deletes()) {
                $admin->assertConfirmationMatches($command->confirmedEmail);

                if ($this->admins->hasForeignHistory($admin->id())) {
                    $admin->deletePerson(
                        $this->messages->trans('panel.accounts.deleted_admin_name'),
                        $this->hasher->make(bin2hex(random_bytes(40))),
                        $command->at,
                    );

                    $this->admins->save($admin);
                } else {
                    $this->admins->forget($admin->id());
                }
            } else {
                $admin->revoke($command->at);

                $this->admins->save($admin);
            }

            $facts = $admin->pullEvents();
            $fact = $facts === [] ? null : $facts[count($facts) - 1];

            if ($fact !== null) {
                $this->outbox->record($fact);
            }

            return $fact;
        });

        // Even a replayed command ends the sessions: there is no version of this command
        // whose point is that the account keeps working. A token is a session that does
        // not need a browser, so the machine at the other end of the API is signed out in
        // the same breath.
        $this->sessions->terminate(Audience::Admin, $command->adminId);
        $this->tokens->revokeAllFor(Audience::Admin, $command->adminId);

        if ($fact !== null) {
            $this->events->dispatch($fact);
        }
    }
}
