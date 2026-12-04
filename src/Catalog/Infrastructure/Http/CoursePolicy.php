<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure\Http;

use App\Models\AdminUser;
use App\Models\TraineeUser;

/**
 * Authorisation stays outside the event path: the intent is authorised before it
 * is dispatched, and a listener is never where a 403 is decided.
 *
 * The rule is the account kind, not the fact that a row exists. Writing a course is the
 * admin's work; reading one is what the learners the course is for may do too, because the
 * learner shell shows them. Both kinds arrive here as one union type on purpose: Gate
 * passes whatever account the guard resolved, and a signature that named only AdminUser
 * would answer a learner's token with a TypeError - a 500 where the answer is a 403.
 */
final readonly class CoursePolicy
{
    public function create(AdminUser|TraineeUser $user): bool
    {
        return $user instanceof AdminUser;
    }

    public function view(AdminUser|TraineeUser $user): bool
    {
        return true;
    }

    public function extend(AdminUser|TraineeUser $user): bool
    {
        return $user instanceof AdminUser;
    }

    public function publish(AdminUser|TraineeUser $user): bool
    {
        return $user instanceof AdminUser;
    }

    public function archive(AdminUser|TraineeUser $user): bool
    {
        return $user instanceof AdminUser;
    }
}
