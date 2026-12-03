<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Listener;

use Vakproef\Catalog\Application\Command\SetContentTranslation;
use Vakproef\Catalog\Domain\Event\ContentTranslationRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class SetContentTranslationOnContentTranslationRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(ContentTranslationRequested $event): void
    {
        $this->commands->dispatch(new SetContentTranslation(
            $event->courseId(),
            $event->entityType(),
            $event->entityId(),
            $event->field(),
            $event->locale(),
            $event->value(),
        ));
    }
}
