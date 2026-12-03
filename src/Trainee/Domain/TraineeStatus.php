<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain;

/**
 * Invited: the account exists, the seat is reserved, no password yet, no login.
 * Active: the trainee chose a password and can sign in.
 */
enum TraineeStatus: string
{
    case Invited = 'invited';
    case Active = 'active';

    public function isActive(): bool
    {
        return $this === self::Active;
    }
}
