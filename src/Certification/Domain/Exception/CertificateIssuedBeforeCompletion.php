<?php

declare(strict_types=1);

namespace Vakproef\Certification\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

/**
 * A certificate that predates the completion it certifies is a certificate for
 * something that had not happened yet.
 */
final class CertificateIssuedBeforeCompletion extends \RuntimeException implements DomainRuleViolation
{
    public static function between(\DateTimeImmutable $issuedAt, \DateTimeImmutable $completedAt): self
    {
        return new self(sprintf(
            'A certificate cannot be issued at %s for an enrollment completed at %s.',
            $issuedAt->format(\DATE_ATOM),
            $completedAt->format(\DATE_ATOM),
        ));
    }

    public function errorCode(): string
    {
        return 'certificate_issued_before_completion';
    }
}
