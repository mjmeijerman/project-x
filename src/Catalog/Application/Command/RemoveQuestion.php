<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Dispatched by the listener on QuestionRemovalRequested, and by nothing else.
 */
final readonly class RemoveQuestion implements Command
{
    public function __construct(
        public Id $courseId,
        public string $ownerType,
        public Id $ownerId,
        public Id $questionId,
    ) {}

    public function commandName(): string
    {
        return 'catalog.remove_question';
    }
}
