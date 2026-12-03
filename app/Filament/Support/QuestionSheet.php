<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Illuminate\Validation\ValidationException;
use Vakproef\Catalog\Domain\Event\ExamConfiguredRequested;
use Vakproef\Catalog\Domain\Event\QuestionAuthoredRequested;
use Vakproef\Catalog\Domain\Event\QuestionRemovalRequested;
use Vakproef\Catalog\Domain\Event\QuestionsReorderedRequested;
use Vakproef\Catalog\Domain\Quiz\Question;
use Vakproef\Catalog\Domain\Quiz\QuestionSet;
use Vakproef\Catalog\Domain\Quiz\QuestionSetRepository;
use Vakproef\Catalog\Domain\Quiz\SetOwner;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Id;

/**
 * The panel's view of a question set: the quiz of one lesson, or the final exam.
 *
 * One screen edits the whole set - the questions, their options, which option is right,
 * the explanation of the wrong ones, the order and, for an exam, the pass mark - and every
 * write it causes is an intent event. The panel never saves a question itself, and the
 * rules (two to five options, exactly one correct, text in every locale) live in the
 * aggregate: what is checked here is only what a form can check before writing, so a
 * refused form leaves the set untouched instead of half saved.
 */
final readonly class QuestionSheet
{
    public function __construct(
        private QuestionSetRepository $sets,
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    /**
     * The owner key the form offers: `exam`, or the id of a lesson.
     */
    public function owner(Id $courseId, string $key): SetOwner
    {
        return $key === 'exam' ? SetOwner::exam($courseId) : SetOwner::lesson(Id::fromString($key));
    }

    /**
     * @return array{pass_mark: ?int, questions: list<array<string, mixed>>}
     */
    public function defaults(Id $courseId, string $key): array
    {
        $set = $this->sets->get($this->owner($courseId, $key));

        return [
            'pass_mark' => $set?->passMark()?->percent(),
            'questions' => $set === null ? [] : $this->rows($set),
        ];
    }

    /**
     * Writes the whole set: the rows as they were submitted, in that order.
     *
     * @param  list<array<string, mixed>>  $questions
     */
    public function write(Id $courseId, string $key, array $questions, ?int $passMark): void
    {
        $owner = $this->owner($courseId, $key);

        $this->assertAnswerable($questions);

        $stored = $this->sets->get($owner);
        $storedIds = $stored === null ? [] : array_map(static fn (Question $question): string => $question->id()->toString(), $stored->questions());

        $submittedIds = [];

        foreach ($questions as $row) {
            $questionId = $this->idIn($row, 'question_id');
            $submittedIds[] = $questionId->toString();

            $this->events->dispatch(new QuestionAuthoredRequested(
                Id::generate(),
                $this->clock->now(),
                $courseId,
                $owner->type(),
                $owner->id(),
                $questionId,
                $this->textIn($row, 'prompt'),
                $this->textIn($row, 'explanation'),
                $this->optionsIn($row),
            ));
        }

        foreach (array_diff($storedIds, $submittedIds) as $removed) {
            $this->events->dispatch(new QuestionRemovalRequested(
                Id::generate(),
                $this->clock->now(),
                $courseId,
                $owner->type(),
                $owner->id(),
                Id::fromString($removed),
            ));
        }

        // New questions are appended and removed ones leave a gap, so the order the form
        // showed is only true once the set is told about it.
        if ($submittedIds !== [] && $this->resultingOrder($storedIds, $submittedIds) !== $submittedIds) {
            $this->events->dispatch(new QuestionsReorderedRequested(
                Id::generate(),
                $this->clock->now(),
                $courseId,
                $owner->type(),
                $owner->id(),
                array_map(static fn (string $id): Id => Id::fromString($id), $submittedIds),
            ));
        }

        if ($owner->isExam() && $passMark !== null && $stored?->passMark()?->percent() !== $passMark) {
            $this->events->dispatch(new ExamConfiguredRequested(
                Id::generate(),
                $this->clock->now(),
                $courseId,
                $passMark,
            ));
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(QuestionSet $set): array
    {
        $rows = [];

        foreach ($set->questions() as $question) {
            $options = [];

            foreach ($question->options() as $option) {
                $options[] = [
                    'option_id' => $option->id()->toString(),
                    'label_nl' => $option->label()->in('nl'),
                    'label_en' => $option->label()->in('en'),
                    'correct' => $option->isCorrect(),
                ];
            }

            $rows[] = [
                'question_id' => $question->id()->toString(),
                'prompt_nl' => $question->prompt()->in('nl'),
                'prompt_en' => $question->prompt()->in('en'),
                'explanation_nl' => $question->explanation()->in('nl'),
                'explanation_en' => $question->explanation()->in('en'),
                'options' => $options,
            ];
        }

        return $rows;
    }

    /**
     * The order the set ends up in after the writes above: what it kept, then what is new.
     *
     * @param  list<string>  $storedIds
     * @param  list<string>  $submittedIds
     * @return list<string>
     */
    private function resultingOrder(array $storedIds, array $submittedIds): array
    {
        $order = [];

        foreach ($storedIds as $stored) {
            if (in_array($stored, $submittedIds, true)) {
                $order[] = $stored;
            }
        }

        foreach ($submittedIds as $submitted) {
            if (! in_array($submitted, $storedIds, true)) {
                $order[] = $submitted;
            }
        }

        return $order;
    }

    /**
     * What a form can see before writing: two to five options, and exactly one of them right.
     *
     * @param  list<array<string, mixed>>  $questions
     */
    private function assertAnswerable(array $questions): void
    {
        foreach ($questions as $row) {
            $options = is_array($row['options'] ?? null) ? $row['options'] : [];
            $correct = 0;

            foreach ($options as $option) {
                if (is_array($option) && self::truthy($option['correct'] ?? null)) {
                    $correct++;
                }
            }

            if (count($options) < 2 || count($options) > 5) {
                throw ValidationException::withMessages([
                    'data.questions' => __('catalog.question_needs_options'),
                ]);
            }

            if ($correct !== 1) {
                throw ValidationException::withMessages([
                    'data.questions' => __('catalog.question_needs_one_correct'),
                ]);
            }
        }
    }

    /**
     * A toggle arrives as a boolean from the form and as a checked string from a request.
     */
    private static function truthy(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'on'], true);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function idIn(array $row, string $field): Id
    {
        $value = $row[$field] ?? null;

        return is_string($value) && $value !== '' ? Id::fromString($value) : Id::generate();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    private function textIn(array $row, string $field): array
    {
        $text = [];

        foreach (['nl', 'en'] as $locale) {
            $value = $row[$field.'_'.$locale] ?? '';

            $text[$locale] = is_string($value) ? $value : '';
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array{option_id: string, label: array<string, string>, correct: bool}>
     */
    private function optionsIn(array $row): array
    {
        $options = is_array($row['options'] ?? null) ? $row['options'] : [];
        $written = [];

        foreach ($options as $option) {
            if (! is_array($option)) {
                continue;
            }

            $labels = [];

            foreach (['nl', 'en'] as $locale) {
                $value = $option['label_'.$locale] ?? '';
                $labels[$locale] = is_string($value) ? $value : '';
            }

            $written[] = [
                'option_id' => $this->idIn($option, 'option_id')->toString(),
                'label' => $labels,
                'correct' => self::truthy($option['correct'] ?? null),
            ];
        }

        return $written;
    }
}
