<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Exception;

/**
 * An admin cannot remove the account they are signed in with.
 *
 * The panel shows the action anyway and answers with this sentence: a hidden button
 * teaches nobody why the door is shut, and the person who tries knows where they are.
 */
final class SelfRemovalRefused extends \RuntimeException implements DomainRuleViolation
{
    public static function becauseItIsYou(): self
    {
        return new self('An admin cannot revoke or delete their own account.');
    }

    public function errorCode(): string
    {
        return 'self_removal_refused';
    }
}
