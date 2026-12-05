<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use InvalidArgumentException;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Account\Identities;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Application\InvitationMailer;
use Vakproef\Trainee\Domain\Exception\EmailAlreadyInUse;
use Vakproef\Trainee\Domain\Exception\TraineeAlreadyInCourse;
use Vakproef\Trainee\Domain\InvitationToken;
use Vakproef\Trainee\Domain\Trainee;
use Vakproef\Trainee\Domain\TraineeRepository;

/**
 * All-or-nothing: the row and the fact event that Enrollment listens for share one
 * transaction. The mail goes out after the commit, so a rolled-back invitation never
 * reaches an inbox - the one failure mode a person would not understand.
 *
 * Three answers, because an admin typing an address is asking one of three questions:
 *
 * - the address is new: create the account "invited" (address, reserved seat, token
 *   hash, no password) and mail a set-password link;
 * - the address has an account that already works: hand it the seat and mail a notice
 *   with no link, because there is nothing to set up;
 * - the address has an account and already holds a seat in this course: refuse, in a
 *   sentence, and mail nothing. A second enrollment for the same person in the same
 *   course is the one thing a double click must not produce.
 *
 * And one more, which is the fourth address in the matrix: the address has no trainee
 * account, but somebody on this instance already signs in with it - an admin. That person
 * gets a seat, not an invitation: the row is attached to the identity they already have,
 * so the password, the second factor and the session they use for the panel are the ones
 * that open the course. Mailing them a set-password link would ask them to set up a second
 * account they do not need.
 */
final readonly class InviteTraineeHandler implements CommandHandler
{
    public function __construct(
        private TraineeRepository $trainees,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private InvitationMailer $mailer,
        private Identities $identities,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof InviteTrainee) {
            throw UnexpectedCommand::for(InviteTrainee::class, $command::class);
        }

        /** @var array{0: InvitationToken|null, 1: Trainee|null, 2: list<DomainEvent>, 3: array{0: Trainee, 1: Id}|null} $result */
        $result = $this->transactions->transactional(function () use ($command): array {
            // A re-dispatched intent (a double click, a retried command) finds the
            // account it already made and does nothing else.
            if ($this->trainees->get($command->traineeId) !== null) {
                return [null, null, [], null];
            }

            $existing = $this->trainees->byEmail($command->email);

            if ($existing !== null) {
                return $this->forExistingAccount($existing, $command);
            }

            if ($command->courseId !== null && $command->enrollmentId !== null && $this->identities->byEmail($command->email->toString()) !== null) {
                return $this->forKnownPerson($command);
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

            return [$token, $trainee, $events, null];
        });

        [$token, $trainee, $events, $noticed] = $result;

        foreach ($events as $event) {
            $this->events->dispatch($event);
        }

        if ($token !== null && $trainee !== null) {
            $this->mailer->send($trainee, $token);
        }

        if ($noticed !== null) {
            $this->mailer->sendSeatNotice(
                $noticed[0],
                $noticed[1],
                $command->courseTitle ?? throw new InvalidArgumentException(
                    'a seat notice names the course it is about, and this command carries no title',
                ),
            );
        }
    }

    /**
     * @return array{0: InvitationToken|null, 1: Trainee|null, 2: list<DomainEvent>, 3: array{0: Trainee, 1: Id}|null}
     */
    private function forExistingAccount(Trainee $existing, InviteTrainee $command): array
    {
        $courseId = $command->courseId;
        $enrollmentId = $command->enrollmentId;

        if ($courseId !== null && $existing->courseId() !== null && $existing->courseId()->equals($courseId)) {
            throw TraineeAlreadyInCourse::for($courseId);
        }

        // An account whose link was never used is still one account: inviting the same
        // address again is a refusal, not a second invitation. The panel's resend
        // action is the way to mail that link once more.
        if (! $existing->status()->isActive()) {
            throw EmailAlreadyInUse::for($existing->email());
        }

        if ($courseId === null || $enrollmentId === null) {
            // An account and no course to hand over: nothing to do, and nothing to say.
            return [null, null, [], null];
        }

        $existing->handSeat($courseId, $enrollmentId, $command->requestedAt);
        $this->trainees->save($existing);

        $events = $existing->pullEvents();

        foreach ($events as $event) {
            $this->outbox->record($event);
        }

        // The notice needs the course, and the aggregate keeps no seat on the account:
        // the seat lives in the SeatGranted event, so the command's answer carries it.
        return [null, $existing, $events, [$existing, $courseId]];
    }

    /**
     * The address belongs to somebody who already signs in here: attach a learner role to
     * their identity and hand over the seat.
     *
     * No token is minted and no password is touched, so nothing about the admin door
     * changes; the ``save`` writes a trainee row that points at the identity the address
     * already owns.
     *
     * @return array{0: InvitationToken|null, 1: Trainee|null, 2: list<DomainEvent>, 3: array{0: Trainee, 1: Id}|null}
     */
    private function forKnownPerson(InviteTrainee $command): array
    {
        /** @var Id $courseId */
        $courseId = $command->courseId;
        /** @var Id $enrollmentId */
        $enrollmentId = $command->enrollmentId;

        $trainee = Trainee::attachSeat(
            $command->traineeId,
            $command->name,
            $command->email,
            $courseId,
            $enrollmentId,
            $command->requestedAt,
        );

        $this->trainees->save($trainee);

        $events = $trainee->pullEvents();

        foreach ($events as $event) {
            $this->outbox->record($event);
        }

        return [null, $trainee, $events, [$trainee, $courseId]];
    }
}
