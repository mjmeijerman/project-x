<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Quiz;

use Vakproef\Shared\Domain\Id;

/**
 * One question of a set, with its answer key.
 *
 * The correct option lives here and not in a view model: the page a trainee reads is
 * built from this object minus that field, and the score is computed from it, so there is
 * exactly one copy of the answer and it is on the server.
 */
final readonly class ProjectedQuestion
{
    /**
     * @param  array<string, string>  $prompt  locale => text
     * @param  array<string, string>  $explanation  locale => text
     * @param  list<ProjectedOption>  $options
     */
    public function __construct(
        private Id $id,
        private int $position,
        private array $prompt,
        private array $explanation,
        private array $options,
        private string $correctOptionId,
    ) {}

    public function id(): Id
    {
        return $this->id;
    }

    public function position(): int
    {
        return $this->position;
    }

    /**
     * @return array<string, string>
     */
    public function prompt(): array
    {
        return $this->prompt;
    }

    /**
     * @return array<string, string>
     */
    public function explanation(): array
    {
        return $this->explanation;
    }

    public function promptIn(string $locale): string
    {
        return $this->prompt[$locale] ?? $this->prompt['nl'] ?? '';
    }

    public function explanationIn(string $locale): string
    {
        return $this->explanation[$locale] ?? $this->explanation['nl'] ?? '';
    }

    /**
     * @return list<ProjectedOption>
     */
    public function options(): array
    {
        return $this->options;
    }

    public function correctOptionId(): string
    {
        return $this->correctOptionId;
    }

    public function accepts(string $optionId): bool
    {
        return $this->correctOptionId === $optionId;
    }

    public function optionLabel(string $optionId, string $locale): string
    {
        foreach ($this->options as $option) {
            if ($option->id() === $optionId) {
                return $option->labelIn($locale);
            }
        }

        return '';
    }
}
