<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

/**
 * The checklist of one lesson on one page, together with the body that page renders.
 *
 * The body arrives with the task items taken out: those lines became the checkboxes, and
 * a read-only copy of them under the real list would be the same three tasks twice.
 */
final readonly class LessonChecklistView
{
    /**
     * @param  list<ChecklistItemView>  $items
     */
    public function __construct(
        public string $body,
        public array $items,
    ) {}

    public function isEmpty(): bool
    {
        return $this->items === [];
    }
}
