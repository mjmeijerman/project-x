<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

use Vakproef\Shared\Domain\Id;

/**
 * Port: the courses one learner holds. Access is the enrollment and nothing else, so
 * both answers come from the enrollments table: a course this learner is not enrolled
 * in is not a course they can ask about.
 */
interface LearnerCourses
{
    /**
     * @return list<LearnerCourseSummary>
     */
    public function forLearner(Id $learnerId): array;

    public function course(Id $learnerId, Id $courseId): ?LearnerCourse;

    /**
     * The enrollment this learner holds for this course, and null when they hold none.
     *
     * A page identifies a course, never an enrollment: the server looks the enrollment
     * up from the session and the course id, so a url cannot name somebody else's.
     */
    public function enrollment(Id $learnerId, Id $courseId): ?Id;
}
