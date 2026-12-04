<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Vakproef\Catalog\Domain\Content\ContentFields;
use Vakproef\Catalog\Domain\Content\ContentTranslations;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Shared\Domain\Id;

/**
 * The title as the panel shows it: in the panel's language, with Dutch behind it.
 *
 * The `courses.title` column is one value and the catalogue is two languages, so the
 * list cannot read the column and call it the title. It reads the same translations the
 * learner pages read, falls back to Dutch (the language a course is authored in first)
 * and then to the column, which is what a course written before translations existed
 * still has.
 *
 * The rows on one page are looked up once each, keyed by id, so paging ten courses is
 * ten lookups on an indexed table and not ten per render.
 */
final readonly class CourseTitles
{
    public function __construct(private ContentTranslations $translations) {}

    public function of(CourseRecord $record): string
    {
        $title = $this->translations
            ->text(ContentFields::COURSE, Id::fromString($record->id), 'title')
            ->inOrFallback(app()->getLocale());

        return $title ?? (string) $record->title;
    }
}
