<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure\Http;

use App\Models\AdminUser;
use App\Models\TraineeUser;

/**
 * Who may withdraw a certificate: the admin, and only the admin.
 *
 * Not the learner the certificate was issued to - a learner who can revoke their own
 * certificate can erase the record of a fail - and not "whoever the guard happened to
 * resolve". A learner's token reaches this method and is refused here, which is a 403 and
 * not a 500, so the union type is load-bearing; the reason is in CoursePolicy.
 */
final readonly class CertificatePolicy
{
    public function revoke(AdminUser|TraineeUser $user): bool
    {
        return $user instanceof AdminUser;
    }
}
