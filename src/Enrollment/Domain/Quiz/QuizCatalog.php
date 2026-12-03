<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Quiz;

use Vakproef\Shared\Domain\Id;

/**
 * Reads the question sets this context projected from the catalog's fact events.
 *
 * A port, so the domain asks "does this lesson have a quiz" without importing anything
 * from the catalog: the answer comes from this context's own table.
 */
interface QuizCatalog
{
    public function lessonQuiz(Id $courseId, Id $lessonId): ?ProjectedQuestionSet;

    public function finalExam(Id $courseId): ?ProjectedQuestionSet;
}
