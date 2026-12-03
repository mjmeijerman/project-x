<?php

declare(strict_types=1);

namespace App\Http\Controllers\Learner;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Vakproef\Enrollment\Application\Query\LearnerCourse;
use Vakproef\Enrollment\Application\Query\LearnerCourses;
use Vakproef\Enrollment\Application\Query\ReadCourseMaterial;
use Vakproef\Enrollment\Application\Query\ReadQuiz;
use Vakproef\Enrollment\Domain\Event\EnrollmentWithdrawalRequested;
use Vakproef\Enrollment\Domain\Event\LessonCompletionRequested;
use Vakproef\Enrollment\Domain\Event\QuizAttemptRequested;
use Vakproef\Enrollment\Domain\Quiz\Attempt;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\DomainErrorPresenter;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

/**
 * One course, as its own learner sees it, and the two writes it offers.
 *
 * The url names a course and a lesson; the enrollment is looked up from the session, so
 * "answer somebody else's quiz" is not a check this code performs - it is a thing the
 * route cannot express. A course this learner is not enrolled in answers 404, the same
 * answer a course that does not exist gets.
 *
 * Reads go straight to the queries; every write is exactly one intent event.
 */
final readonly class LearnerCourseController
{
    public function __construct(
        private LearnerCourses $courses,
        private ReadCourseMaterial $material,
        private ReadQuiz $quizzes,
        private EventDispatcher $events,
        private Clock $clock,
        private Redirector $redirects,
        private DomainErrorPresenter $errors,
    ) {}

    public function show(Request $request, string $course): View
    {
        $courseId = Id::fromString($course);
        $learner = Id::fromString((string) $request->user('trainee')?->getAuthIdentifier());
        $view = $this->course($learner, $courseId);
        $enrollment = $this->enrollment($learner, $courseId);
        $locale = app()->getLocale();

        // The curriculum's own titles travel with the request: a lesson whose text has not
        // reached this context yet still has a name, and a page never shows a number where
        // a title belongs.
        $lessonTitles = [];

        foreach ($view->lessons as $lesson) {
            $lessonTitles[$lesson->lessonId] = $lesson->title;
        }

        $material = $this->material->course($courseId, $view->title, $lessonTitles, $locale);

        $quizzes = [];

        // Feedback is read from the attempt that was recorded, never from the session: the
        // verdict on the page is the stored one, and a reload shows the same record instead
        // of hiding it.
        $feedback = [];

        foreach ($view->lessons as $lesson) {
            $lessonId = Id::fromString($lesson->lessonId);

            $quizzes[$lesson->lessonId] = $this->quizzes->lessonQuiz($enrollment, $courseId, $lessonId, $locale);
            $feedback[$lesson->lessonId] = $this->quizzes->lessonFeedback($enrollment, $courseId, $lessonId, $locale);
        }

        return view('learner.course', [
            'course' => $view,
            'material' => $material,
            'quizzes' => $quizzes,
            'exam' => $this->quizzes->finalExam($enrollment, $courseId, $locale),
            'feedback' => $feedback,
            'lessonOrder' => array_map(static fn ($lesson): string => $lesson->lessonId, $view->lessons),
        ]);
    }

    public function completeLesson(Request $request, string $course, string $lesson): RedirectResponse
    {
        $courseId = Id::fromString($course);
        $enrollment = $this->enrollment($this->learner($request), $courseId);

        try {
            $this->events->dispatch(new LessonCompletionRequested(
                Id::generate(),
                $this->clock->now(),
                $enrollment,
                Id::fromString($lesson),
            ));
        } catch (DomainRuleViolation $refusal) {
            // A lesson that is already done, one whose prerequisites are open, or one that
            // has questions of its own: a sentence on the page, not a 409 in a browser.
            return $this->redirects
                ->route('learner.courses.show', ['course' => $course])
                ->withErrors(['lesson' => $this->errors->refusal($refusal)->message]);
        }

        return $this->redirects->route('learner.courses.show', ['course' => $course]);
    }

    public function attemptLessonQuiz(Request $request, string $course, string $lesson): RedirectResponse
    {
        $courseId = Id::fromString($course);
        $lessonId = Id::fromString($lesson);
        $enrollment = $this->enrollment($this->learner($request), $courseId);

        try {
            $this->events->dispatch(new QuizAttemptRequested(
                Id::generate(),
                $this->clock->now(),
                $enrollment,
                Attempt::LESSON,
                $lessonId,
                self::answers($request),
            ));
        } catch (DomainRuleViolation $refusal) {
            return $this->redirects
                ->route('learner.courses.show', ['course' => $course])
                ->withErrors(['quiz' => $this->errors->refusal($refusal)->message]);
        }

        return $this->redirects->route('learner.courses.show', ['course' => $course]);
    }

    /**
     * Verwijderen: the learner gives the seat back.
     *
     * One intent event and nothing else. The command, the aggregate change and the fact
     * are the same path an admin's revocation takes, which is why the next request for
     * this course is a 404 without this method knowing about it.
     */
    public function withdraw(Request $request, string $course): RedirectResponse
    {
        $courseId = Id::fromString($course);
        $enrollment = $this->enrollment($this->learner($request), $courseId);

        try {
            $this->events->dispatch(new EnrollmentWithdrawalRequested(
                Id::generate(),
                $this->clock->now(),
                $enrollment,
            ));
        } catch (DomainRuleViolation $refusal) {
            return $this->redirects
                ->route('learner.courses.show', ['course' => $course])
                ->withErrors(['withdrawal' => $this->errors->refusal($refusal)->message]);
        }

        return $this->redirects
            ->route('learner.courses.index')
            ->with('status', __('trainee.courses.withdrawn'));
    }

    /**
     * @return array<string, string>
     */
    private static function answers(Request $request): array
    {
        $submitted = $request->input('answers');

        if (! is_array($submitted)) {
            return [];
        }

        $answers = [];

        foreach ($submitted as $questionId => $optionId) {
            if (is_string($questionId) && is_string($optionId) && $optionId !== '') {
                $answers[$questionId] = $optionId;
            }
        }

        return $answers;
    }

    private function course(Id $learner, Id $courseId): LearnerCourse
    {
        $view = $this->courses->course($learner, $courseId);

        if ($view === null) {
            abort(404);
        }

        return $view;
    }

    private function enrollment(Id $learner, Id $courseId): Id
    {
        $enrollment = $this->courses->enrollment($learner, $courseId);

        if ($enrollment === null) {
            abort(404);
        }

        return $enrollment;
    }

    private function learner(Request $request): Id
    {
        return Id::fromString((string) $request->user('trainee')?->getAuthIdentifier());
    }
}
