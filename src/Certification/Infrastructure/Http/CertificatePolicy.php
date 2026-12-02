<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Http;

use App\Models\User;

/**
 * Who may withdraw a certificate.
 *
 * The panel's admin guard and the API's session guard both hand in an authenticated
 * user, and that is the whole rule for now: a learner cannot revoke anything because a
 * learner has no way in. Fine-grained roles are a later PR, and they land here, not in
 * a listener.
 */
final readonly class CertificatePolicy
{
    public function revoke(User $user): bool
    {
        return $user->exists;
    }
}
