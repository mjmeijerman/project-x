<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Exception;

/**
 * TENANT names an instance that does not exist in config/instance.php.
 *
 * The message lists the valid values: an operator who typed "huisartsen" has to
 * be able to fix it from the exception alone.
 */
final class UnknownInstance extends \InvalidArgumentException implements DomainRuleViolation
{
    /**
     * @param  list<string>  $valid
     */
    public static function named(string $slug, array $valid): self
    {
        return new self(sprintf(
            'TENANT="%s" is not a known instance. Valid values: %s.',
            $slug,
            implode(', ', $valid),
        ));
    }

    /**
     * @param  list<string>  $valid
     */
    public static function locale(string $slug, string $locale, array $valid): self
    {
        return new self(sprintf(
            'Instance "%s" declares locale "%s"; valid locales are: %s.',
            $slug,
            $locale,
            implode(', ', $valid),
        ));
    }

    public function errorCode(): string
    {
        return 'unknown_instance';
    }
}
