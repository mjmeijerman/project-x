<?php

declare(strict_types=1);

namespace Credentia\Certification\Application\Query;

use Credentia\Certification\Domain\CertificateNumber;
use Credentia\Shared\Domain\Id;

/**
 * Reads are queries: the controller asks this and renders the answer, no event involved.
 */
interface FindCertificate
{
    public function byId(Id $certificateId): ?CertificateView;

    public function byNumber(CertificateNumber $number): ?CertificateView;
}
