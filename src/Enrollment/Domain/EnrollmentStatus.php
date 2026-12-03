<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain;

enum EnrollmentStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    // The learner took their own seat away: the same loss of access as a cancellation,
    // said in the words of the person it happened to.
    case Withdrawn = 'withdrawn';

    public function isActive(): bool
    {
        return $this === self::Active;
    }
}
