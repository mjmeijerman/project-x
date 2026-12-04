<?php

declare(strict_types=1);

namespace Vakproef\Certification\Application\Query;

use Vakproef\Certification\Domain\CertificateReference;
use Vakproef\Shared\Domain\Id;

/**
 * Reads are queries: the controller asks this and renders the answer, no event involved.
 */
interface FindCertificate
{
    public function byId(Id $certificateId): ?CertificateView;

    public function byReference(CertificateReference $reference): ?CertificateView;
}
