<?php

declare(strict_types=1);

namespace Vakproef\Certification\Application\Command;

use Vakproef\Certification\Application\CourseTitles;
use Vakproef\Certification\Application\EventLedger;
use Vakproef\Certification\Domain\Certificate;
use Vakproef\Certification\Domain\CertificateReferences;
use Vakproef\Certification\Domain\CertificateRepository;
use Vakproef\Certification\Domain\Exception\CertificateAlreadyIssued;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Writes the certificate, its outbox row and its dedupe row in one transaction.
 *
 * A re-delivered enrollment event stops at the ledger before a reference is drawn, so a
 * replay cannot burn a reference or issue a second certificate.
 */
final readonly class IssueCertificateHandler implements CommandHandler
{
    public function __construct(
        private CertificateRepository $certificates,
        private CertificateReferences $references,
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
                $this->references->next($issuedAt),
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
