<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Quiz;

use Vakproef\Catalog\Domain\Content\TranslatedText;
use Vakproef\Catalog\Domain\Event\QuestionSetChanged;
use Vakproef\Catalog\Domain\Exception\InvalidQuestion;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * The questions of one lesson, or the course's final exam, and its pass mark.
 *
 * The aggregate owns the rules: positions run 1..n with no gaps, exactly one correct
 * option per question (asked of Question), and a pass mark that only a course-level set
 * may carry. It records one fact per write carrying the whole set, so Enrollment can
 * project a set without ever calling back into this context.
 */
final class QuestionSet
{
    /** @var list<DomainEvent> */
    private array $events = [];

    /**
     * @param  list<Question>  $questions
     */
    private function __construct(
        private readonly Id $id,
        private readonly Id $courseId,
        private readonly SetOwner $owner,
        private array $questions,
        private ?PassMark $passMark,
        private int $version,
    ) {}

    public static function open(Id $id, Id $courseId, SetOwner $owner): self
    {
        return new self($id, $courseId, $owner, [], null, 1);
    }

    /**
     * @param  list<Question>  $questions
     */
    public static function reconstitute(Id $id, Id $courseId, SetOwner $owner, array $questions, ?PassMark $passMark, int $version): self
    {
        return new self($id, $courseId, $owner, array_values($questions), $passMark, $version);
    }

    /**
     * Adds a question, or replaces the one with this id. Editing in place keeps the
     * position, so a correction does not silently reorder the test.
     *
     * @param  list<Option>  $options
     */
    public function author(Id $questionId, TranslatedText $prompt, TranslatedText $explanation, array $options, \DateTimeImmutable $at): void
    {
        $position = count($this->questions) + 1;

        foreach ($this->questions as $existing) {
            if ($existing->id()->equals($questionId)) {
                $position = $existing->position();

                break;
            }
        }

        $question = new Question($questionId, $position, $prompt, $explanation, array_values($options));

        $questions = [];

        foreach ($this->questions as $existing) {
            $questions[] = $existing->id()->equals($questionId) ? $question : $existing;
        }

        if (count($questions) === count($this->questions) && ! $this->contains($questionId)) {
            $questions[] = $question;
        }

        $this->questions = self::numbered($questions);
        $this->version++;

        $this->record(new QuestionSetChanged(Id::generate(), $at, $this->courseId, $this->id, $this->owner, $this->questions, $this->passMark, $this->version));
    }

    public function remove(Id $questionId, \DateTimeImmutable $at): void
    {
        if (! $this->contains($questionId)) {
            throw InvalidQuestion::because(sprintf('Question %s is not in this set.', $questionId->toString()));
        }

        $questions = [];

        foreach ($this->questions as $question) {
            if (! $question->id()->equals($questionId)) {
                $questions[] = $question;
            }
        }

        $this->questions = self::numbered($questions);
        $this->version++;

        $this->record(new QuestionSetChanged(Id::generate(), $at, $this->courseId, $this->id, $this->owner, $this->questions, $this->passMark, $this->version));
    }

    /**
     * @param  list<Id>  $questionIds  the whole set, in the order it is asked
     */
    public function reorder(array $questionIds, \DateTimeImmutable $at): void
    {
        if (count($questionIds) !== count($this->questions)) {
            throw InvalidQuestion::because('A reorder names every question of the set exactly once.');
        }

        $byId = [];

        foreach ($this->questions as $question) {
            $byId[$question->id()->toString()] = $question;
        }

        $questions = [];

        foreach ($questionIds as $questionId) {
            $key = $questionId->toString();

            if (! isset($byId[$key])) {
                throw InvalidQuestion::because(sprintf('Question %s is not in this set.', $key));
            }

            $questions[] = $byId[$key];
            unset($byId[$key]);
        }

        $this->questions = self::numbered($questions);
        $this->version++;

        $this->record(new QuestionSetChanged(Id::generate(), $at, $this->courseId, $this->id, $this->owner, $this->questions, $this->passMark, $this->version));
    }

    public function setPassMark(PassMark $passMark, \DateTimeImmutable $at): void
    {
        if (! $this->owner->isExam()) {
            throw InvalidQuestion::because('Only the final exam of a course has a pass mark.');
        }

        $this->passMark = $passMark;
        $this->version++;

        $this->record(new QuestionSetChanged(Id::generate(), $at, $this->courseId, $this->id, $this->owner, $this->questions, $this->passMark, $this->version));
    }

    public function id(): Id
    {
        return $this->id;
    }

    public function courseId(): Id
    {
        return $this->courseId;
    }

    public function owner(): SetOwner
    {
        return $this->owner;
    }

    /**
     * @return list<Question>
     */
    public function questions(): array
    {
        return $this->questions;
    }

    public function passMark(): ?PassMark
    {
        return $this->passMark;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function isEmpty(): bool
    {
        return $this->questions === [];
    }

    /**
     * @return list<DomainEvent>
     */
    public function pullEvents(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }

    private function contains(Id $questionId): bool
    {
        foreach ($this->questions as $question) {
            if ($question->id()->equals($questionId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<Question>  $questions
     * @return list<Question>
     */
    private static function numbered(array $questions): array
    {
        $position = 1;
        $numbered = [];

        foreach ($questions as $question) {
            $numbered[] = $question->movedTo($position);
            $position++;
        }

        return $numbered;
    }

    private function record(DomainEvent $event): void
    {
        $this->events[] = $event;
    }
}
