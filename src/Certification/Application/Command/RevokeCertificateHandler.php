<?php

declare(strict_types=1);

namespace Vakproef\Certification\Application\Command;

use Vakproef\Certification\Domain\CertificateRepository;
use Vakproef\Certification\Domain\Exception\CertificateNotFound;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;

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
