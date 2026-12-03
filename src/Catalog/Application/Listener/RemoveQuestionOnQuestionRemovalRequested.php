<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Listener;

use Vakproef\Catalog\Application\Command\RemoveQuestion;
use Vakproef\Catalog\Domain\Event\QuestionRemovalRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class RemoveQuestionOnQuestionRemovalRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(QuestionRemovalRequested $event): void
    {
        $this->commands->dispatch(new RemoveQuestion(
            $event->courseId(),
            $event->ownerType(),
            $event->ownerId(),
            $event->questionId(),
        ));
    }
}
