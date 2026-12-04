<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Http;

use App\Models\AdminUser;
use App\Models\TraineeUser;

/**
 * Authorisation stays outside the event path: the intent is authorised before it
 * is dispatched, and a listener is never where a 403 is decided.
 *
 * The rule is ownership. A learner's token names exactly one learner, so it may enrol that
 * learner and complete lessons on that learner's enrollments - and no other. An admin's
 * token is not a learner: the panel has its own screens for looking, and letting the API
 * write a learner's progress would be an admin acting as somebody else, which is an
 * impersonation question this method deliberately does not answer.
 *
 * Both account kinds are in the union because Gate hands over whatever the guard resolved;
 * naming only TraineeUser would make an admin's call a TypeError, and a 500 is not an
 * answer to "may I".
 */
final readonly class EnrollmentPolicy
{
    /**
     * The learner id comes from the request, so this is a comparison and nothing else:
     * there is no row to leak, which is why a mismatch is a plain 403.
     */
    public function enroll(AdminUser|TraineeUser $user, string $learnerId): bool
    {
        return $this->isOwner($user, $learnerId);
    }

    /**
     * The learner id comes from the enrollment the controller already read. The controller
     * turns a false here into the same 404 an unknown id gets, so a learner cannot use this
     * route to find out whose enrollment a uuid belongs to; the rule itself stays here.
     */
    public function completeLesson(AdminUser|TraineeUser $user, string $learnerId): bool
    {
        return $this->isOwner($user, $learnerId);
    }

    private function isOwner(AdminUser|TraineeUser $user, string $learnerId): bool
    {
        return $user instanceof TraineeUser && (string) $user->getAuthIdentifier() === $learnerId;
    }
}
