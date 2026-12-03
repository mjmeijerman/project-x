<?php

declare(strict_types=1);

namespace App\Http\Controllers\Learner;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Vakproef\Enrollment\Application\Query\LearnerCourse;
use Vakproef\Enrollment\Application\Query\LearnerCourses;
use Vakproef\Enrollment\Domain\Event\LessonCompletionRequested;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\DomainErrorPresenter;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

/**
 * One course, as its own learner sees it, and the one button on it.
 *
 * The url names a course and a lesson; the enrollment is looked up from the session, so
 * "complete a lesson for somebody else's enrollment" is not a check this code performs -
 * it is a thing the route cannot express. A course this learner is not enrolled in
 * answers 404, the same answer a course that does not exist gets.
 */
final readonly class LearnerCourseController
{
    public function __construct(
        private LearnerCourses $courses,
        private EventDispatcher $events,
        private Clock $clock,
        private Redirector $redirects,
        private DomainErrorPresenter $errors,
    ) {}

    public function show(Request $request, string $course): View
    {
        return view('learner.course', ['course' => $this->course($request, $course)]);
    }

    public function completeLesson(Request $request, string $course, string $lesson): RedirectResponse
    {
        $courseId = Id::fromString($course);

        $enrollment = $this->courses->enrollment($this->learner($request), $courseId);

        if ($enrollment === null) {
            abort(404);
        }

        try {
            $this->events->dispatch(new LessonCompletionRequested(
                Id::generate(),
                $this->clock->now(),
                $enrollment,
                Id::fromString($lesson),
            ));
        } catch (DomainRuleViolation $refusal) {
            // A lesson that is already done, or one whose prerequisites are open, is a
            // click a person made twice or out of order: a sentence on the page, not a
            // 409 page in a browser.
            return $this->redirects
                ->route('learner.courses.show', ['course' => $course])
                ->withErrors(['lesson' => $this->errors->refusal($refusal)->message]);
        }

        return $this->redirects->route('learner.courses.show', ['course' => $course]);
    }

    private function course(Request $request, string $course): LearnerCourse
    {
        $view = $this->courses->course($this->learner($request), Id::fromString($course));

        if ($view === null) {
            abort(404);
        }

        return $view;
    }

    private function learner(Request $request): Id
    {
        return Id::fromString((string) $request->user('trainee')?->getAuthIdentifier());
    }
}
