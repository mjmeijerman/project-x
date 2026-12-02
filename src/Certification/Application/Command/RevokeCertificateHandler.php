<?php

declare(strict_types=1);

namespace Credentia\Certification\Application\Command;

use Credentia\Certification\Domain\CertificateRepository;
use Credentia\Certification\Domain\Exception\CertificateNotFound;
use Credentia\Shared\Application\CommandHandler;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Application\Exception\UnexpectedCommand;
use Credentia\Shared\Application\Outbox;
use Credentia\Shared\Application\TransactionManager;
use Credentia\Shared\Domain\Clock;
use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Event\DomainEvent;

final readonly class RevokeCertificateHandler implements CommandHandler
{
    public function __construct(
        private CertificateRepository $certificates,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof RevokeCertificate) {
            throw UnexpectedCommand::for(RevokeCertificate::class, $command::class);
        }

        $revokedAt = $this->clock->now();

        /** @var list<DomainEvent> $recorded */
        $recorded = $this->transactions->transactional(function () use ($command, $revokedAt): array {
            $certificate = $this->certificates->get($command->certificateId);

            if ($certificate === null) {
                throw CertificateNotFound::withId($command->certificateId);
            }

            $certificate->revoke($revokedAt, $command->reason);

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
