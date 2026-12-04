<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Application\Translation\TranslatesMessages;
use Vakproef\Shared\Domain\Account\AccountTokens;
use Vakproef\Shared\Domain\Account\ApiTokens;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\SessionTerminator;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Exception\AccountNotFound;
use Vakproef\Trainee\Application\LearnerHistory;
use Vakproef\Trainee\Domain\Exception\TraineeHasActiveEnrolment;
use Vakproef\Trainee\Domain\TraineeRepository;

/**
 * Revoke or delete a learner's account, in one transaction, then end the sessions.
 *
 * A seat that is still held is a refusal, not a cascade: withdrawing an enrollment
 * belongs to Enrollment, writes Enrollment's facts and tells the course, so it stays its
 * own action with its own sentence. The refusal names the course, because that is the
 * thing the admin has to go and do.
 *
 * Outstanding links die with the access: the invitation hash is cleared on the row and
 * every password-reset token for the address is revoked in the same commit, so a mailed
 * link is worthless the moment this returns.
 *
 * A delete that nothing outside the account names removes the row and frees the address.
 * One that a seat or a certificate still points at leaves a tombstone with a placeholder
 * name and an address nobody owns, and the person is gone from every page that reads it.
 */
final readonly class RemoveTraineeAccountHandler implements CommandHandler
{
    public function __construct(
        private TraineeRepository $trainees,
        private LearnerHistory $history,
        private AccountTokens $tokens,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private SessionTerminator $sessions,
        private ApiTokens $apiTokens,
        private TranslatesMessages $messages,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof RemoveTraineeAccount) {
            throw UnexpectedCommand::for(RemoveTraineeAccount::class, $command::class);
        }

        /** @var DomainEvent|null $fact */
        $fact = $this->transactions->transactional(function () use ($command): ?DomainEvent {
            $trainee = $this->trainees->get($command->traineeId);

            if ($trainee === null) {
                throw AccountNotFound::forAudience('trainee', $command->traineeId->toString());
            }

            if ($trainee->isDeleted()) {
                return null;
            }

            $course = $this->history->activeCourseName($command->traineeId);

            if ($course !== null) {
                throw TraineeHasActiveEnrolment::forCourse($course);
            }

            $email = $trainee->email()->toString();

            if ($command->removal->deletes()) {
                $trainee->assertConfirmationMatches($command->confirmedEmail);

                if ($this->history->hasRecords($command->traineeId)) {
                    $trainee->deletePerson(
                        $this->messages->trans('panel.accounts.deleted_trainee_name'),
                        $command->at,
                    );

                    $this->trainees->save($trainee);
                } else {
                    $this->trainees->delete($command->traineeId);
                }
            } else {
                $trainee->revokeAccess($command->at);

                $this->trainees->save($trainee);
            }

            $this->tokens->revokeAllFor(Audience::Trainee, $email, $command->at);

            $facts = $trainee->pullEvents();
            $fact = $facts === [] ? null : $facts[count($facts) - 1];

            if ($fact !== null) {
                $this->outbox->record($fact);
            }

            return $fact;
        });

        $this->sessions->terminate(Audience::Trainee, $command->traineeId->toString());
        $this->apiTokens->revokeAllFor(Audience::Trainee, $command->traineeId->toString());

        if ($fact !== null) {
            $this->events->dispatch($fact);
        }
    }
}
