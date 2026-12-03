<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Quiz;

use Vakproef\Catalog\Domain\Content\TranslatedText;
use Vakproef\Catalog\Domain\Exception\InvalidQuestion;
use Vakproef\Shared\Domain\Id;

/**
 * One multiple-choice question: a prompt, 2 to 5 options, one of them correct, and a
 * sentence explaining why the wrong options are wrong.
 *
 * The rules live in the constructor because every road in - the panel, the seeder, a
 * future importer - has to pass through it: a one-option question can never be answered,
 * two correct options cannot be scored, and an explanation that is missing turns
 * feedback into "foei".
 */
final readonly class Question
{
    public const MIN_OPTIONS = 2;

    public const MAX_OPTIONS = 5;

    /**
     * @param  list<Option>  $options
     */
    public function __construct(
        private Id $id,
        private int $position,
        private TranslatedText $prompt,
        private TranslatedText $explanation,
        private array $options,
    ) {
        if ($position < 1) {
            throw InvalidQuestion::because('A question position starts at 1.');
        }

        if (count($options) < self::MIN_OPTIONS) {
            throw InvalidQuestion::because(sprintf('A question needs at least %d options; this one has %d.', self::MIN_OPTIONS, count($options)));
        }

        if (count($options) > self::MAX_OPTIONS) {
            throw InvalidQuestion::because(sprintf('A question takes at most %d options; this one has %d.', self::MAX_OPTIONS, count($options)));
        }

        $correct = 0;

        foreach ($options as $option) {
            if ($option->isCorrect()) {
                $correct++;
            }
        }

        if ($correct !== 1) {
            throw InvalidQuestion::because(sprintf('A question has exactly one correct option; this one has %d.', $correct));
        }

        if (! $prompt->isComplete()) {
            throw InvalidQuestion::because('A question prompt needs a value in every shipped locale.');
        }

        if (! $explanation->isComplete()) {
            throw InvalidQuestion::because('A question needs an explanation of the wrong answers in every shipped locale.');
        }

        foreach ($options as $option) {
            if (! $option->label()->isComplete()) {
                throw InvalidQuestion::because('Every option label needs a value in every shipped locale.');
            }
        }
    }

    public function id(): Id
    {
        return $this->id;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function prompt(): TranslatedText
    {
        return $this->prompt;
    }

    public function explanation(): TranslatedText
    {
        return $this->explanation;
    }

    /**
     * @return list<Option>
     */
    public function options(): array
    {
        return $this->options;
    }

    public function correctOptionId(): Id
    {
        foreach ($this->options as $option) {
            if ($option->isCorrect()) {
                return $option->id();
            }
        }

        // Unreachable: the constructor refuses anything but exactly one correct option.
        // @codeCoverageIgnoreStart
        throw InvalidQuestion::because('A question has no correct option.');
        // @codeCoverageIgnoreEnd
    }

    public function isCorrectOption(Id $optionId): bool
    {
        return $this->correctOptionId()->equals($optionId);
    }

    public function movedTo(int $position): self
    {
        return new self($this->id, $position, $this->prompt, $this->explanation, $this->options);
    }
}
