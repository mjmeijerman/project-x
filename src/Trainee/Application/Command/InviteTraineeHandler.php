<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Trainee\Application\InvitationMailer;
use Vakproef\Trainee\Domain\Exception\EmailAlreadyInUse;
use Vakproef\Trainee\Domain\InvitationToken;
use Vakproef\Trainee\Domain\Trainee;
use Vakproef\Trainee\Domain\TraineeRepository;

/**
 * All-or-nothing: the account row and the fact event that Enrollment listens for share
 * one transaction. The mail goes out after the commit, so a rolled-back invitation
 * never reaches an inbox - the one failure mode a person would not understand.
 *
 * The account is created "invited": an address, a reserved seat and a token hash, and
 * no password. There is nothing to sign in with until the person holding the link has
 * chosen one.
 */
final readonly class InviteTraineeHandler implements CommandHandler
{
    public function __construct(
        private TraineeRepository $trainees,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private InvitationMailer $mailer,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof InviteTrainee) {
            throw UnexpectedCommand::for(InviteTrainee::class, $command::class);
        }

        /** @var array{0: InvitationToken|null, 1: Trainee|null, 2: list<DomainEvent>} $result */
        $result = $this->transactions->transactional(function () use ($command): array {
            // A re-dispatched intent (a double click, a retried command) finds the
            // account it already made and does nothing else.
            if ($this->trainees->get($command->traineeId) !== null) {
                return [null, null, []];
            }

            if ($this->trainees->byEmail($command->email) !== null) {
                throw EmailAlreadyInUse::for($command->email);
            }

            $token = InvitationToken::mint();

            $trainee = Trainee::invite(
                $command->traineeId,
                $command->name,
                $command->email,
                $command->courseId,
                $command->enrollmentId,
                $token,
                $command->requestedAt,
            );

            $this->trainees->save($trainee);

            $events = $trainee->pullEvents();

            foreach ($events as $event) {
                $this->outbox->record($event);
            }

            return [$token, $trainee, $events];
        });

        [$token, $trainee, $events] = $result;

        foreach ($events as $event) {
            $this->events->dispatch($event);
        }

        if ($token !== null && $trainee !== null) {
            $this->mailer->send($trainee, $token);
        }
    }
}
