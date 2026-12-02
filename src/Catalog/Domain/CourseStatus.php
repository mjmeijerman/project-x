<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain;

/**
 * Where a course sits in its life: a draft is being built, a published course is
 * what Enrollment may enrol learners in, an archived course is history.
 */
enum CourseStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';

    public function isDraft(): bool
    {
        return $this === self::Draft;
    }

    public function isPublished(): bool
    {
        return $this === self::Published;
    }

    public function isArchived(): bool
    {
        return $this === self::Archived;
    }
}
