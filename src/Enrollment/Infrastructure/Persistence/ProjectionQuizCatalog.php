<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Vakproef\Enrollment\Domain\Quiz\Attempt;
use Vakproef\Enrollment\Domain\Quiz\ProjectedOption;
use Vakproef\Enrollment\Domain\Quiz\ProjectedQuestion;
use Vakproef\Enrollment\Domain\Quiz\ProjectedQuestionSet;
use Vakproef\Enrollment\Domain\Quiz\QuizCatalog;
use Vakproef\Shared\Domain\Id;

/**
 * The question sets, read back out of this context's projection.
 */
final readonly class ProjectionQuizCatalog implements QuizCatalog
{
    public function lessonQuiz(Id $courseId, Id $lessonId): ?ProjectedQuestionSet
    {
        return $this->setFor(Attempt::LESSON, $lessonId, $courseId);
    }

    public function finalExam(Id $courseId): ?ProjectedQuestionSet
    {
        return $this->setFor(Attempt::EXAM, $courseId, $courseId);
    }

    private function setFor(string $ownerType, Id $ownerId, Id $courseId): ?ProjectedQuestionSet
    {
        $record = QuestionSetProjectionRecord::query()
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId->toString())
            ->first();

        if (! $record instanceof QuestionSetProjectionRecord) {
            return null;
        }

        $questions = [];

        foreach ($record->questions as $question) {
            $options = [];

            foreach (self::listOf($question, 'options') as $option) {
                $options[] = new ProjectedOption(
                    (string) ($option['option_id'] ?? ''),
                    (int) ($option['position'] ?? 0),
                    self::translations($option['label'] ?? []),
                );
            }

            $questions[] = new ProjectedQuestion(
                Id::fromString((string) $question['question_id']),
                (int) ($question['position'] ?? 0),
                self::translations($question['prompt'] ?? []),
                self::translations($question['explanation'] ?? []),
                $options,
                (string) ($question['correct_option_id'] ?? ''),
            );
        }

        return new ProjectedQuestionSet(
            $ownerType,
            $ownerId,
            Id::fromString((string) $record->course_id),
            $record->pass_mark === null ? null : (int) $record->pass_mark,
            $questions,
        );
    }

    /**
     * @param  array<string, mixed>  $question
     * @return list<array<string, mixed>>
     */
    private static function listOf(array $question, string $key): array
    {
        $value = $question[$key] ?? [];

        if (! is_array($value)) {
            return [];
        }

        $rows = [];

        foreach ($value as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @return array<string, string>
     */
    private static function translations(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $translations = [];

        foreach ($value as $locale => $text) {
            if (is_string($locale) && is_string($text)) {
                $translations[$locale] = $text;
            }
        }

        return $translations;
    }
}
