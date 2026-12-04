<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Checklist;

/**
 * One task the author wrote into a lesson body: `- [ ] ripgrep vindt de regel`.
 *
 * `checkedByAuthor` is what the box in the markdown said - `- [x]` means "ticked by
 * default when a learner first reads this lesson", the way a completed example is
 * written. It is never a stored row: a default is content, a tick is an answer.
 */
final readonly class ChecklistItem
{
    public function __construct(
        public ChecklistItemKey $key,
        public string $text,
        public bool $checkedByAuthor,
    ) {}
}
