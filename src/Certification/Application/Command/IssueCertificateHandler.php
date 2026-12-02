<?php

declare(strict_types=1);

namespace Credentia\Certification\Application\Command;

use Credentia\Certification\Application\CourseTitles;
use Credentia\Certification\Application\EventLedger;
use Credentia\Certification\Domain\Certificate;
use Credentia\Certification\Domain\CertificateNumbers;
use Credentia\Certification\Domain\CertificateRepository;
use Credentia\Certification\Domain\Exception\CertificateAlreadyIssued;
use Credentia\Shared\Application\CommandHandler;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Application\Exception\UnexpectedCommand;
use Credentia\Shared\Application\Outbox;
use Credentia\Shared\Application\TransactionManager;
use Credentia\Shared\Domain\Clock;
use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Writes the certificate, its outbox row and its dedupe row in one transaction.
 *
 * A re-delivered enrollment event stops at the ledger before a number is allocated, so
 * a replay cannot burn a number or issue a second certificate.
 */
final readonly class IssueCertificateHandler implements CommandHandler
{
    public function __construct(
        private CertificateRepository $certificates,
        private CertificateNumbers $numbers,
        private CourseTitles $titles,
        private EventLedger $ledger,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof IssueCertificate) {
            throw UnexpectedCommand::for(IssueCertificate::class, $command::class);
        }

        $issuedAt = $this->clock->now();

        /** @var list<DomainEvent> $recorded */
        $recorded = $this->transactions->transactional(function () use ($command, $issuedAt): array {
            if (! $this->ledger->claim($command->enrollmentEventId, $issuedAt)) {
                return [];
            }

            if ($this->certificates->issuedTo($command->learnerId, $command->courseId) !== null) {
                throw CertificateAlreadyIssued::for($command->learnerId, $command->courseId);
            }

            $certificate = Certificate::issue(
                Id::generate(),
                $this->numbers->next($issuedAt),
                $command->learnerId,
                $command->learnerName,
                $command->courseId,
                $this->titles->titleFor($command->courseId),
                $issuedAt,
                $command->completedAt,
            );

            $this->certificates->save($certificate);

            $events = $certificate->pullEvents();

            foreach ($events as $event) {
                $this->outbox->record($event);
            }

            return $events;
        });

        foreach ($recorded as $event) {
            $this->events->dispatch($event);
        }
    }
}
