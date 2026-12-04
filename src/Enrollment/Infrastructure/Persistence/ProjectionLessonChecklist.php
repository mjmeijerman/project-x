<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Vakproef\Enrollment\Application\Query\ChecklistItemView;
use Vakproef\Enrollment\Application\Query\LessonChecklistView;
use Vakproef\Enrollment\Application\Query\ReadLessonChecklist;
use Vakproef\Enrollment\Domain\Checklist\ChecklistTasks;
use Vakproef\Enrollment\Domain\ChecklistRepository;
use Vakproef\Shared\Domain\Id;

/**
 * The checklist on the page, read out of the body and out of this learner's own answers.
 *
 * The order is the body's, which is the author's: inserting an item above another changes
 * nothing here either, because an item is found by its key and not by its place.
 */
final readonly class ProjectionLessonChecklist implements ReadLessonChecklist
{
    public function __construct(private ChecklistRepository $checklists) {}

    public function for(Id $enrollmentId, string $lessonId, string $body): LessonChecklistView
    {
        $items = ChecklistTasks::parse($body);
        $checklist = $this->checklists->get($enrollmentId, Id::fromString($lessonId));

        $views = [];

        foreach ($items as $item) {
            // A learner's own answer wins over the author's default, in both directions:
            // an item the author ticked and this learner unticked reads unticked.
            $checked = $checklist->hasAnswered($item->key)
                ? $checklist->isTicked($item->key)
                : $item->checkedByAuthor;

            $views[] = new ChecklistItemView($item->key->toString(), $item->text, $checked);
        }

        return new LessonChecklistView(ChecklistTasks::withoutItems($body), $views);
    }
}
