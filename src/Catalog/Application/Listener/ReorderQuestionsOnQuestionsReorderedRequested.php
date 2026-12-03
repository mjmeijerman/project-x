<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Listener;

use Vakproef\Catalog\Application\Command\ReorderQuestions;
use Vakproef\Catalog\Domain\Event\QuestionsReorderedRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class ReorderQuestionsOnQuestionsReorderedRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(QuestionsReorderedRequested $event): void
    {
        $this->commands->dispatch(new ReorderQuestions(
            $event->courseId(),
            $event->ownerType(),
            $event->ownerId(),
            $event->questionIds(),
        ));
    }
}
