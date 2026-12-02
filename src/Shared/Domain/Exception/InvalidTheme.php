<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Exception;

/**
 * A theme token outside the closed set: not a colour of the form #rrggbb, not a
 * shipped font stack, an unknown density or mode, or an empty brand.
 *
 * The failure is loud at boot on purpose. A bad token that silently falls back to
 * a default is a typo nobody finds; a token set that cannot be loaded is a
 * deployment that stops before it serves a page with the wrong colours.
 */
final class InvalidTheme extends \InvalidArgumentException implements DomainRuleViolation
{
    public static function because(string $reason): self
    {
        return new self('theme: '.$reason);
    }

    public function errorCode(): string
    {
        return 'invalid_theme';
    }
}
