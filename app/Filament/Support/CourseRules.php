<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Credentia\Catalog\Domain\Course;
use Credentia\Catalog\Domain\CourseRepository;
use Credentia\Catalog\Infrastructure\Persistence\CourseRecord;
use Credentia\Shared\Domain\Id;

/**
 * What the catalog aggregate allows, asked once per row per render.
 *
 * The panel has no rule of its own: every answer below is a predicate on Course, so an
 * action the panel hides and a write the aggregate refuses cannot disagree.
 *
 * The table asks three questions for every row, and a row is the same aggregate, so the
 * answer is cached for the length of a render. The key carries the record's version -
 * the aggregate bumps it on every change - so a page that re-renders after a write asks
 * again instead of trusting the row it drew a moment ago. Registered as a scoped
 * binding: the cache never outlives a request.
 */
final class CourseRules
{
    /** @var array<string, Course|null> */
    private array $loaded = [];

    public function __construct(private readonly CourseRepository $courses) {}

    public function canBePublished(CourseRecord $record): bool
    {
        return $this->for($record)?->canBePublished() ?? false;
    }

    public function canBeEdited(CourseRecord $record): bool
    {
        return $this->for($record)?->canBeEdited() ?? false;
    }

    public function canBeArchived(CourseRecord $record): bool
    {
        return $this->for($record)?->canBeArchived() ?? false;
    }

    private function for(CourseRecord $record): ?Course
    {
        $key = $record->id.':'.$record->version;

        if (! array_key_exists($key, $this->loaded)) {
            $this->loaded[$key] = $this->courses->get(Id::fromString($record->id));
        }

        return $this->loaded[$key];
    }
}
