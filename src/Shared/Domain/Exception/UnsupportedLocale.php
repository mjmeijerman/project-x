<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Exception;

/**
 * A locale that is not one of the two an instance ships (nl, en).
 */
final class UnsupportedLocale extends \InvalidArgumentException implements DomainRuleViolation
{
    /**
     * @param  list<string>  $shipped
     */
    public static function named(string $locale, array $shipped): self
    {
        return new self(sprintf(
            '"%s" is not a shipped locale. Shipped locales: %s.',
            $locale,
            implode(', ', $shipped),
        ));
    }

    public function errorCode(): string
    {
        return 'unsupported_locale';
    }
}
