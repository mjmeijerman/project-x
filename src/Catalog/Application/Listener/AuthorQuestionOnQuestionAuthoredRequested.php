<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Listener;

use Vakproef\Catalog\Application\Command\AuthorQuestion;
use Vakproef\Catalog\Domain\Event\QuestionAuthoredRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class AuthorQuestionOnQuestionAuthoredRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(QuestionAuthoredRequested $event): void
    {
        $this->commands->dispatch(new AuthorQuestion(
            $event->courseId(),
            $event->ownerType(),
            $event->ownerId(),
            $event->questionId(),
            $event->prompt(),
            $event->explanation(),
            $event->options(),
        ));
    }
}
