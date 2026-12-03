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

    /**
     * The score of every lesson quiz this enrollment has answered, in basis points.
     *
     * The lesson index shows a finished lesson with the score it earned, and a course is
     * up to twenty lessons long: asking per lesson would be twenty queries for one list.
     * One read, keyed by lesson id, and the page formats what came back.
     *
     * @return array<string, int> lesson id => basis points of the last attempt
     */
    public function lessonScores(Id $enrollmentId): array;
}
