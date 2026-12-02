<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain;

enum EnrollmentStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';
    case Completed = 'completed';

    public function isActive(): bool
    {
        return $this === self::Active;
    }
}
