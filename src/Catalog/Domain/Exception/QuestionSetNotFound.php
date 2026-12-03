<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use Vakproef\Shared\Domain\Exception\MissingResource;

final class QuestionSetNotFound extends \RuntimeException implements MissingResource
{
    public static function for(string $ownerType, string $ownerId): self
    {
        return new self(sprintf('The %s %s has no question set.', $ownerType, $ownerId));
    }

    public function errorCode(): string
    {
        return 'question_set_not_found';
    }
}
