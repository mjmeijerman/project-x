<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Content;

use Vakproef\Shared\Domain\Id;

/**
 * Where a lesson's duration is kept, next to the lesson it describes.
 */
interface LessonDetails
{
    public function put(Id $courseId, Id $lessonId, LessonDetail $detail): void;

    public function minutes(Id $courseId, Id $lessonId): ?int;
}
