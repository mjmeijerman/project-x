<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

/**
 * An option as the page renders it - label only, never whether it is the right one.
 */
final readonly class QuizOptionView
{
    public function __construct(
        public string $id,
        public string $label,
    ) {}
}
