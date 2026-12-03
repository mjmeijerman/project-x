<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Vakproef\Enrollment\Application\Query\QuizFeedback;
use Vakproef\Enrollment\Application\Query\QuizOptionView;
use Vakproef\Enrollment\Application\Query\QuizQuestionView;
use Vakproef\Enrollment\Application\Query\QuizView;
use Vakproef\Enrollment\Application\Query\ReadQuiz;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\Quiz\Attempt;
use Vakproef\Enrollment\Domain\Quiz\ProjectedQuestion;
use Vakproef\Enrollment\Domain\Quiz\ProjectedQuestionSet;
use Vakproef\Enrollment\Domain\Quiz\QuizCatalog;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Id;

/**
 * The page a trainee answers, built from the projection minus the answer key.
 *
 * Everything about the attempt (best score, count, when the next one opens, whether they
 * already passed) is read from the attempts table, so the numbers on the page are the
 * numbers the domain used.
 */
final readonly class ProjectionQuiz implements ReadQuiz
{
    public function __construct(
        private QuizCatalog $sets,
        private Clock $clock,
    ) {}

    public function lessonQuiz(Id $enrollmentId, Id $courseId, Id $lessonId, string $locale): ?QuizView
    {
        return $this->view($this->sets->lessonQuiz($courseId, $lessonId), $enrollmentId, $locale);
    }

    public function finalExam(Id $enrollmentId, Id $courseId, string $locale): ?QuizView
    {
        return $this->view($this->sets->finalExam($courseId), $enrollmentId, $locale);
    }

    public function lessonFeedback(Id $enrollmentId, Id $courseId, Id $lessonId, string $locale): array
    {
        $set = $this->sets->lessonQuiz($courseId, $lessonId);

        if ($set === null) {
            return [];
        }

        $attempt = AttemptRecord::query()
            ->where('enrollment_id', $enrollmentId->toString())
            ->where('owner_type', $set->ownerType())
            ->where('owner_id', $set->ownerId()->toString())
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();

        if (! $attempt instanceof AttemptRecord) {
            return [];
        }

        $feedback = [];

        foreach ($set->questions() as $question) {
            $chosen = (string) ($attempt->answers[$question->id()->toString()] ?? '');

            $feedback[] = new QuizFeedback(
                $question->id()->toString(),
                $question->promptIn($locale),
                $question->optionLabel($chosen, $locale),
                $question->optionLabel($question->correctOptionId(), $locale),
                $question->explanationIn($locale),
                $chosen === $question->correctOptionId(),
            );
        }

        return $feedback;
    }

    public function lessonScores(Id $enrollmentId): array
    {
        // The last attempt per lesson, in one pass: the index shows what the learner
        // ended with, and a lesson answered twice is not two lines in the list.
        $rows = AttemptRecord::query()
            ->where('enrollment_id', $enrollmentId->toString())
            ->where('owner_type', Attempt::LESSON)
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get(['owner_id', 'score_basis_points']);

        $scores = [];

        foreach ($rows as $row) {
            $scores[(string) $row->owner_id] = (int) $row->score_basis_points;
        }

        return $scores;
    }

    private function view(?ProjectedQuestionSet $set, Id $enrollmentId, string $locale): ?QuizView
    {
        if ($set === null) {
            return null;
        }

        $questions = [];

        foreach ($set->questions() as $question) {
            $questions[] = $this->question($question, $locale);
        }

        $attempts = AttemptRecord::query()
            ->where('enrollment_id', $enrollmentId->toString())
            ->where('owner_type', $set->ownerType())
            ->where('owner_id', $set->ownerId()->toString())
            ->orderBy('recorded_at')
            ->get();

        $best = null;
        $passed = false;
        $lastFailedAt = null;

        foreach ($attempts as $attempt) {
            $score = (int) $attempt->score_basis_points;

            if ($best === null || $score > $best) {
                $best = $score;
            }

            if ((bool) $attempt->passed) {
                $passed = true;
            } elseif ($set->isExam()) {
                $lastFailedAt = (string) $attempt->recorded_at;
            }
        }

        $retryAt = null;

        if ($set->isExam() && ! $passed && $lastFailedAt !== null) {
            $opens = (new \DateTimeImmutable($lastFailedAt))->modify(sprintf('+%d minutes', Enrollment::RETRY_WAIT_MINUTES));

            if ($opens > $this->clock->now()) {
                $retryAt = $opens->format('Y-m-d H:i');
            }
        }

        return new QuizView(
            $set->ownerType(),
            $set->ownerId()->toString(),
            $set->isExam(),
            $set->passMark(),
            $questions,
            $best,
            $attempts->count(),
            $retryAt,
            $passed,
        );
    }

    private function question(ProjectedQuestion $question, string $locale): QuizQuestionView
    {
        $options = [];

        foreach ($question->options() as $option) {
            $options[] = new QuizOptionView($option->id(), $option->labelIn($locale));
        }

        return new QuizQuestionView($question->id()->toString(), $question->position(), $question->promptIn($locale), $options);
    }
}
