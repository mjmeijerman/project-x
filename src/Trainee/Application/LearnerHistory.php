<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application;

use Vakproef\Shared\Domain\Id;

/**
 * What the other contexts already know about a learner, asked as a question instead of
 * read out of their tables.
 *
 * Two answers, both used by removing an account: whether a seat is still held (that
 * refusal names the course), and whether anything at all names this learner (that is
 * what decides between a tombstone and a deleted row). Enrollment and Certification own
 * those records; this port is how Trainee asks without importing either context.
 */
interface LearnerHistory
{
    /**
     * The title of the course this learner still holds an active seat in, if any.
     */
    public function activeCourseName(Id $learnerId): ?string;

    /**
     * Whether a seat or a certificate somewhere names this learner.
     */
    public function hasRecords(Id $learnerId): bool;
}
