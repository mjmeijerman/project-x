<?php

declare(strict_types=1);

namespace Credentia\Certification\Application\Listener;

use Credentia\Certification\Application\Command\RevokeCertificate;
use Credentia\Certification\Domain\Event\CertificateRevocationRequested;
use Credentia\Shared\Application\CommandBus;

final readonly class RevokeCertificateOnCertificateRevocationRequested
{
    public function __construct(private CommandBus $commands) {}

    public function __invoke(CertificateRevocationRequested $event): void
    {
        $this->commands->dispatch(new RevokeCertificate($event->certificateId(), $event->reason()));
    }
}
