<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * What checking a mailed code can answer.
 *
 * Five answers, and the browser is told one of them: the log line names which, the
 * response does not, because "this code has expired" is a hint a guesser can use and
 * the person who owns the mailbox can read the other sentence ("vraag een nieuwe aan")
 * without it.
 */
enum EmailCodeResult
{
    case Accepted;

    case Wrong;

    case Expired;

    case Exhausted;

    case Missing;

    public function accepted(): bool
    {
        return $this === self::Accepted;
    }

    /**
     * The log line, which is the only place these five are allowed to differ.
     */
    public function reason(): string
    {
        return match ($this) {
            self::Accepted => 'accepted',
            self::Wrong => 'wrong_code',
            self::Expired => 'expired_code',
            self::Exhausted => 'too_many_attempts',
            self::Missing => 'no_code_issued',
        };
    }
}
