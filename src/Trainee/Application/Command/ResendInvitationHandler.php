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
use Vakproef\Trainee\Domain\InvitationToken;
use Vakproef\Trainee\Domain\Trainee;
use Vakproef\Trainee\Domain\TraineeRepository;

/**
 * A new link, and the old one stops working the moment this commits.
 *
 * An address nobody invited, and an account that is already active, get the same quiet
 * nothing: the form is open to anyone, and a page that answers differently for a known
 * address than for an unknown one is a directory of who trains here.
 */
final readonly class ResendInvitationHandler implements CommandHandler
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
        if (! $command instanceof ResendInvitation) {
            throw UnexpectedCommand::for(ResendInvitation::class, $command::class);
        }

        /** @var array{0: InvitationToken|null, 1: Trainee|null, 2: list<DomainEvent>} $result */
        $result = $this->transactions->transactional(function () use ($command): array {
            $trainee = $this->trainees->byEmail($command->email);

            if ($trainee === null || $trainee->status()->isActive()) {
                return [null, null, []];
            }

            $token = InvitationToken::mint();

            $trainee->reissue($token, $command->requestedAt);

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
