<?php

declare(strict_types=1);

namespace Credentia\Certification\Domain\Exception;

use Credentia\Shared\Domain\Exception\MissingResource;
use Credentia\Shared\Domain\Id;

final class CertificateNotFound extends \RuntimeException implements MissingResource
{
    public static function withId(Id $certificateId): self
    {
        return new self(sprintf('Certificate %s does not exist.', $certificateId->toString()));
    }

    public function errorCode(): string
    {
        return 'certificate_not_found';
    }
}
