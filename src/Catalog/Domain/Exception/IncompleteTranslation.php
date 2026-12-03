<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

/**
 * A course was asked to publish while a required field is still missing a locale. The
 * message names the field, because "this course is incomplete" sends an admin hunting.
 */
final class IncompleteTranslation extends \RuntimeException implements DomainRuleViolation
{
    /**
     * @param  list<string>  $locales
     */
    public static function for(string $entityType, string $entityId, string $field, array $locales): self
    {
        return new self(sprintf(
            'The %s %s has no %s %s, so this course cannot be published.',
            $entityType,
            $entityId,
            $field,
            implode('/', $locales),
        ));
    }

    public function errorCode(): string
    {
        return 'incomplete_translation';
    }
}
