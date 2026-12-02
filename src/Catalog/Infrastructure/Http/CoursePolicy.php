<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Http;

use App\Models\User;

/**
 * Authorisation stays outside the event path: the intent is authorised before it
 * is dispatched, and a listener is never where a 403 is decided.
 */
final class CoursePolicy
{
    public function create(User $user): bool
    {
        return $user->exists;
    }

    public function view(User $user): bool
    {
        return $user->exists;
    }

    public function extend(User $user): bool
    {
        return $user->exists;
    }

    public function publish(User $user): bool
    {
        return $user->exists;
    }

    public function archive(User $user): bool
    {
        return $user->exists;
    }
}
