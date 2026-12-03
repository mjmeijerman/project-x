<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Quiz;

use Vakproef\Shared\Domain\Id;

/**
 * Stores and restores a question set, next to the aggregate it stores.
 */
interface QuestionSetRepository
{
    public function get(SetOwner $owner): ?QuestionSet;

    public function save(QuestionSet $set): void;

    /**
     * Every set a course has: one per lesson that has a quiz, plus the final exam.
     *
     * @return list<QuestionSet>
     */
    public function forCourse(Id $courseId): array;
}
