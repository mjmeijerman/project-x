<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Dispatched by the listener on QuestionAuthoredRequested, and by nothing else.
 */
final readonly class AuthorQuestion implements Command
{
    /**
     * @param  array<string, string>  $prompt
     * @param  array<string, string>  $explanation
     * @param  list<array{option_id: string, label: array<string, string>, correct: bool}>  $options
     */
    public function __construct(
        public Id $courseId,
        public string $ownerType,
        public Id $ownerId,
        public Id $questionId,
        public array $prompt,
        public array $explanation,
        public array $options,
    ) {}

    public function commandName(): string
    {
        return 'catalog.author_question';
    }
}
