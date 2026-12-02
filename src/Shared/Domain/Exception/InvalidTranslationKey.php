<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Exception;

/**
 * A translation key that is not of the form "group.key" (or deeper), or a key the
 * shipped lang files do not contain.
 *
 * The admin overrides values, never keys (ADR-0005): a key that exists only in the
 * database is a key that vanishes from review.
 */
final class InvalidTranslationKey extends \InvalidArgumentException implements DomainRuleViolation
{
    public static function malformed(string $key): self
    {
        return new self(sprintf('"%s" is not a translation key of the form group.key.', $key));
    }

    public static function notShipped(string $key): self
    {
        return new self(sprintf('"%s" is not a key the lang files ship, so it cannot be overridden.', $key));
    }

    public function errorCode(): string
    {
        return 'invalid_translation_key';
    }
}
