<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * Which door an account belongs to.
 *
 * Two, and no third: a trainee signs in to the shell, an admin signs in to the panel,
 * and neither session opens the other (config/auth.php). A token says which door it
 * is for, so a link mailed for the panel cannot set a learner's password.
 */
enum Audience: string
{
    case Trainee = 'trainee';
    case Admin = 'admin';

    public function isAdmin(): bool
    {
        return $this === self::Admin;
    }
}
