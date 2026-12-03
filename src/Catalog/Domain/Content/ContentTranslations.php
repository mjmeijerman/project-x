<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Content;

use Vakproef\Shared\Domain\Id;

/**
 * Reads and writes the one translations table, next to the content it translates.
 *
 * One port for every localised field - a course title, a lesson body, a question prompt
 * - so the caller never has a second mechanism to choose between.
 */
interface ContentTranslations
{
    public function put(string $entityType, Id $entityId, string $field, string $locale, string $value): void;

    public function text(string $entityType, Id $entityId, string $field): TranslatedText;

    /**
     * Every field of one entity, keyed by field name.
     *
     * @param  list<string>  $fields
     * @return array<string, TranslatedText>
     */
    public function fields(string $entityType, Id $entityId, array $fields): array;

    /**
     * @param  list<Id>  $entityIds
     * @param  list<string>  $fields
     * @return array<string, array<string, TranslatedText>> entity id => field => text
     */
    public function forEntities(string $entityType, array $entityIds, array $fields): array;
}
