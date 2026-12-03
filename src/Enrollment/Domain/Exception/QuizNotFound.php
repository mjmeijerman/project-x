<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Exception;

use RuntimeException;
use Vakproef\Shared\Domain\Exception\MissingResource;
use Vakproef\Shared\Domain\Id;

final class QuizNotFound extends RuntimeException implements MissingResource
{
    public static function for(string $ownerType, Id $ownerId): self
    {
        return new self(sprintf('There is no %s quiz "%s" in this course.', $ownerType, $ownerId->toString()));
    }

    public function errorCode(): string
    {
        return 'quiz_not_found';
    }
}
