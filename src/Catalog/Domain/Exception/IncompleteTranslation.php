<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

/**
 * A course was asked to publish while a required field is still missing a locale. The
 * message names the field, because "this course is incomplete" sends an admin hunting.
 *
 * The message is for a log, in English, with the raw ids: the panel reads `field()` and
 * `locales()` and says the same thing to a person in their own language, next to a link
 * to the field. That is why the two are accessors and not only a sentence.
 */
final class IncompleteTranslation extends \RuntimeException implements DomainRuleViolation
{
    /**
     * @param  list<string>  $locales
     */
    private function __construct(
        private readonly string $entityType,
        private readonly string $entityId,
        private readonly string $field,
        private readonly array $locales,
    ) {
        parent::__construct(sprintf(
            'The %s %s has no %s %s, so this course cannot be published.',
            $entityType,
            $entityId,
            $field,
            implode('/', $locales),
        ));
    }

    /**
     * @param  list<string>  $locales
     */
    public static function for(string $entityType, string $entityId, string $field, array $locales): self
    {
        return new self($entityType, $entityId, $field, $locales);
    }

    public function errorCode(): string
    {
        return 'incomplete_translation';
    }

    public function field(): string
    {
        return $this->field;
    }

    /**
     * @return list<string>
     */
    public function locales(): array
    {
        return $this->locales;
    }
}
