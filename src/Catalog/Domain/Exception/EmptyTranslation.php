<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

/**
 * A field was set to nothing. An empty value is not a translation: it is the state a
 * half-translated course is in, and the publish rule refuses it later anyway. Refusing
 * it here means the panel cannot store one in the first place.
 */
final class EmptyTranslation extends \RuntimeException implements DomainRuleViolation
{
    public static function forLocale(string $locale): self
    {
        return new self(sprintf('A translation in "%s" cannot be empty.', $locale));
    }

    public function errorCode(): string
    {
        return 'empty_translation';
    }
}
