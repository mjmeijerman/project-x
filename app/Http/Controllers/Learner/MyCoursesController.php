<?php

declare(strict_types=1);

namespace App\Http\Controllers\Learner;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Vakproef\Enrollment\Application\Query\LearnerCourses;
use Vakproef\Shared\Domain\Id;

/**
 * "Mijn cursussen": the courses this trainee holds an enrollment for.
 *
 * The list is the authorization. There is no filter to forget and no id to guess: the
 * query takes the learner id the session already proved, and a course they are not
 * enrolled in is simply not in the answer.
 */
final readonly class MyCoursesController
{
    public function __construct(private LearnerCourses $courses) {}

    public function index(Request $request): View
    {
        $learner = $request->user('trainee');

        $courses = $this->courses->forLearner(Id::fromString((string) $learner?->getAuthIdentifier()));

        return view('learner.courses', [
            'courses' => $courses,
            'name' => (string) $learner?->getAttribute('name'),
        ]);
    }
}
