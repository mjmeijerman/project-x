<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Listener;

use Vakproef\Catalog\Application\Command\ConfigureExam;
use Vakproef\Catalog\Domain\Event\ExamConfiguredRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class ConfigureExamOnExamConfiguredRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(ExamConfiguredRequested $event): void
    {
        $this->commands->dispatch(new ConfigureExam(
            $event->courseId(),
            $event->passMark(),
        ));
    }
}
