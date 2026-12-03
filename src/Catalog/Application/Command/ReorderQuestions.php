<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Dispatched by the listener on QuestionsReorderedRequested, and by nothing else.
 */
final readonly class ReorderQuestions implements Command
{
    /**
     * @param  list<Id>  $questionIds
     */
    public function __construct(
        public Id $courseId,
        public string $ownerType,
        public Id $ownerId,
        public array $questionIds,
    ) {}

    public function commandName(): string
    {
        return 'catalog.reorder_questions';
    }
}
