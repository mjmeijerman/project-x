<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Vakproef\Catalog\Domain\Course;
use Vakproef\Catalog\Domain\CourseRepository;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Shared\Domain\Id;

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

    /**
     * Whether this course can take a learner at all. The invite action asks it before it
     * is offered, and asks it again - of the aggregate, not of the row that was drawn -
     * before it dispatches, because a course published when the page rendered may be a
     * draft again by the time somebody clicks.
     */
    public function canInvite(CourseRecord $record): bool
    {
        // Asked of the store every time, not of the cache above: the answer decides
        // whether a mail leaves, and the row it is asked with is a render old.
        return $this->courses->get(Id::fromString($record->id))?->acceptsLearners() ?? false;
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
