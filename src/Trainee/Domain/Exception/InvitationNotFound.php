<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Exception;

use Vakproef\Shared\Domain\Exception\MissingResource;

/**
 * No invitation carries this token: it was never issued, or a resend replaced it.
 *
 * The two are the same answer on purpose - a link that no longer works is a link
 * that no longer works, and saying which could tell a stranger that an address was
 * invited once.
 */
final class InvitationNotFound extends \RuntimeException implements MissingResource
{
    public static function forToken(string $tokenHash): self
    {
        return new self(sprintf('No invitation matches token %s.', $tokenHash));
    }

    public function errorCode(): string
    {
        return 'invitation_not_found';
    }
}
