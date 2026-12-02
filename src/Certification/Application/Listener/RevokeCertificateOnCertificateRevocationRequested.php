<?php

declare(strict_types=1);

namespace Vakproef\Certification\Application\Listener;

use Vakproef\Certification\Application\Command\RevokeCertificate;
use Vakproef\Certification\Domain\Event\CertificateRevocationRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class RevokeCertificateOnCertificateRevocationRequested
{
    public function __construct(private CommandBus $commands) {}

    public function __invoke(CertificateRevocationRequested $event): void
    {
        $this->commands->dispatch(new RevokeCertificate($event->certificateId(), $event->reason()));
    }
}
