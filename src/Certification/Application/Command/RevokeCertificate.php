<?php

declare(strict_types=1);

namespace Vakproef\Certification\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Withdraw a certificate. Dispatched by the listener on CertificateRevocationRequested
 * and by nothing else.
 */
final readonly class RevokeCertificate implements Command
{
    public function __construct(
        public Id $certificateId,
        public string $reason,
    ) {}

    public function commandName(): string
    {
        return 'certification.revoke_certificate';
    }
}
