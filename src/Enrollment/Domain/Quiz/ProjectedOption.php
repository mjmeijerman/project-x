<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Quiz;

/**
 * One answer a trainee can pick, as the projection stored it.
 */
final readonly class ProjectedOption
{
    /**
     * @param  array<string, string>  $label  locale => text
     */
    public function __construct(
        private string $id,
        private int $position,
        private array $label,
    ) {}

    public function id(): string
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
    public function label(): array
    {
        return $this->label;
    }

    public function labelIn(string $locale): string
    {
        return $this->label[$locale] ?? $this->label['nl'] ?? '';
    }
}
