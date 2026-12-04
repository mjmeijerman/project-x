<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

/**
 * One checkbox as the lesson page renders it: its key for the form, its text for the
 * label, and whether it reads ticked.
 *
 * `checked` already carries the rule - the learner's own answer where there is one, and
 * the author's `- [x]` where there is not - so the page has no fallback of its own.
 */
final readonly class ChecklistItemView
{
    public function __construct(
        public string $key,
        public string $text,
        public bool $checked,
    ) {}
}
