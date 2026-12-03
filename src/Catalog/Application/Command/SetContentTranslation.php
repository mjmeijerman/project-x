<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Dispatched by the listener on ContentTranslationRequested, and by nothing else.
 */
final readonly class SetContentTranslation implements Command
{
    public function __construct(
        public Id $courseId,
        public string $entityType,
        public Id $entityId,
        public string $field,
        public string $locale,
        public string $value,
    ) {}

    public function commandName(): string
    {
        return 'catalog.set_content_translation';
    }
}
