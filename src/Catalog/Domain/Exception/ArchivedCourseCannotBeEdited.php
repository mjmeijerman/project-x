<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;
use Credentia\Shared\Domain\Id;

final class ArchivedCourseCannotBeEdited extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $courseId): self
    {
        return new self(sprintf('Course %s is archived and cannot change any more.', $courseId->toString()));
    }

    public function errorCode(): string
    {
        return 'archived_course_cannot_be_edited';
    }
}
