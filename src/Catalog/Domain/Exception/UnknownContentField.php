<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

/**
 * A translation for a field or an entity type the content model does not have.
 */
final class UnknownContentField extends \RuntimeException implements DomainRuleViolation
{
    public static function named(string $type, string $field): self
    {
        return new self(sprintf('"%s.%s" is not a translatable field of a course.', $type, $field));
    }

    public function errorCode(): string
    {
        return 'unknown_content_field';
    }
}
