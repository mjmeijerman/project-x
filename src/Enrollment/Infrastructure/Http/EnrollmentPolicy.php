<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Http;

use App\Models\User;

/**
 * Authorisation stays outside the event path: the intent is authorised before it
 * is dispatched, and a listener is never where a 403 is decided.
 */
final class EnrollmentPolicy
{
    public function enroll(User $user): bool
    {
        return $user->exists;
    }

    public function completeLesson(User $user): bool
    {
        return $user->exists;
    }
}
