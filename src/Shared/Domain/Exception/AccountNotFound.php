<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Exception;

/**
 * No account carries this id: it was never created, or it was removed since.
 *
 * The audience is in the message, not in the response: a stranger learns that the id
 * does not exist, and nothing about which kind of account it might have been.
 */
final class AccountNotFound extends \RuntimeException implements MissingResource
{
    public static function forAudience(string $audience, string $id): self
    {
        return new self(sprintf('No %s account matches id %s.', $audience, $id));
    }

    public function errorCode(): string
    {
        return 'account_not_found';
    }
}
