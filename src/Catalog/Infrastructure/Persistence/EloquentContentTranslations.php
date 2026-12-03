<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure\Persistence;

use Vakproef\Catalog\Domain\Content\ContentTranslations;
use Vakproef\Catalog\Domain\Content\TranslatedText;
use Vakproef\Shared\Domain\Id;

/**
 * The translations table, read and written through one repository.
 *
 * Every localised field in the catalog comes from here - the course title, a lesson body,
 * a question prompt - so there is one mechanism to test and one place a missing locale can
 * be found.
 */
final readonly class EloquentContentTranslations implements ContentTranslations
{
    public function put(string $entityType, Id $entityId, string $field, string $locale, string $value): void
    {
        CatalogTranslationRecord::query()->updateOrCreate(
            [
                'entity_type' => $entityType,
                'entity_id' => $entityId->toString(),
                'field' => $field,
                'locale' => $locale,
            ],
            ['value' => $value],
        );
    }

    public function text(string $entityType, Id $entityId, string $field): TranslatedText
    {
        return $this->fields($entityType, $entityId, [$field])[$field] ?? TranslatedText::empty();
    }

    public function fields(string $entityType, Id $entityId, array $fields): array
    {
        $texts = $this->forEntities($entityType, [$entityId], $fields);

        $values = [];

        foreach ($fields as $field) {
            $values[$field] = $texts[$entityId->toString()][$field] ?? TranslatedText::empty();
        }

        return $values;
    }

    public function forEntities(string $entityType, array $entityIds, array $fields): array
    {
        $ids = [];

        foreach ($entityIds as $entityId) {
            $ids[] = $entityId->toString();
        }

        $collected = [];

        if ($ids === []) {
            return [];
        }

        /** @var CatalogTranslationRecord $row */
        foreach (CatalogTranslationRecord::query()
            ->where('entity_type', $entityType)
            ->whereIn('entity_id', $ids)
            ->whereIn('field', $fields)
            ->get() as $row) {
            $collected[$row->entity_id][$row->field][$row->locale] = $row->value;
        }

        $texts = [];

        foreach ($ids as $id) {
            foreach ($fields as $field) {
                $texts[$id][$field] = TranslatedText::of($collected[$id][$field] ?? []);
            }
        }

        return $texts;
    }
}
