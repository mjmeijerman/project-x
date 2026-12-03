<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Quiz;

use Vakproef\Catalog\Domain\Content\TranslatedText;
use Vakproef\Catalog\Domain\Exception\InvalidQuestion;
use Vakproef\Shared\Domain\Id;

/**
 * One answer a trainee may pick, in every locale.
 *
 * Whether it is the correct one is kept here as a flag while a question is being
 * authored - that is what lets the aggregate count the correct options and refuse two -
 * and collapses into the question's single correct id once it is stored.
 */
final readonly class Option
{
    public function __construct(
        private Id $id,
        private int $position,
        private TranslatedText $label,
        private bool $correct,
    ) {
        if ($position < 1) {
            throw InvalidQuestion::because('An option position starts at 1.');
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

    public function label(): TranslatedText
    {
        return $this->label;
    }

    public function isCorrect(): bool
    {
        return $this->correct;
    }

    public function movedTo(int $position): self
    {
        return new self($this->id, $position, $this->label, $this->correct);
    }
}
