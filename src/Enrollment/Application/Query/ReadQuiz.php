<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

use Vakproef\Shared\Domain\Id;

/**
 * Port: the questions a learner may answer, without the answers.
 */
interface ReadQuiz
{
    public function lessonQuiz(Id $enrollmentId, Id $courseId, Id $lessonId, string $locale): ?QuizView;

    public function finalExam(Id $enrollmentId, Id $courseId, string $locale): ?QuizView;

    /**
     * The feedback on the last lesson-quiz attempt, one entry per question.
     *
     * The exam shows a score and nothing else: it is the proof, and handing back the
     * answers would make the next attempt a lookup.
     *
     * @return list<QuizFeedback>
     */
    public function lessonFeedback(Id $enrollmentId, Id $courseId, Id $lessonId, string $locale): array;
}
