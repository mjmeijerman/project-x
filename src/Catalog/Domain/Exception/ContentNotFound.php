<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use RuntimeException;
use Vakproef\Shared\Domain\Exception\MissingResource;

/**
 * A translation names a field on something this course does not contain.
 */
final class ContentNotFound extends RuntimeException implements MissingResource
{
    public static function of(string $entityType, string $entityId): self
    {
        return new self(sprintf('This course has no %s "%s".', $entityType, $entityId));
    }

    public function errorCode(): string
    {
        return 'content_not_found';
    }
}
