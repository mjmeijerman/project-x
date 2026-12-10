<?php

declare(strict_types=1);

namespace App\Http\Controllers\Learner;

use App\Support\OutboxNow;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Vakproef\Enrollment\Application\Query\LearnerCourses;
use Vakproef\Enrollment\Application\Query\ReadQuiz;
use Vakproef\Enrollment\Domain\Event\QuizAttemptRequested;
use Vakproef\Enrollment\Domain\Quiz\Attempt;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\DomainErrorPresenter;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

/**
 * The final exam: a score, a pass mark, and the certificate that hangs off passing it.
 *
 * The page never carries the answers - not before the attempt and not after it. It shows
 * what the trainee scored, whether that was enough, and when a retry opens.
 */
final readonly class LearnerExamController
{
    public function __construct(
        private LearnerCourses $courses,
        private ReadQuiz $quizzes,
        private EventDispatcher $events,
        private Clock $clock,
        private Redirector $redirects,
        private DomainErrorPresenter $errors,
        private OutboxNow $outbox,
    ) {}

    public function show(Request $request, string $course): View
    {
        $courseId = Id::fromString($course);
        $learner = Id::fromString((string) $request->user('trainee')?->getAuthIdentifier());

        $view = $this->courses->course($learner, $courseId);
        $enrollment = $this->courses->enrollment($learner, $courseId);

        if ($view === null || $enrollment === null) {
            abort(404);
        }

        $exam = $this->quizzes->finalExam($enrollment, $courseId, app()->getLocale());

        if ($exam === null) {
            abort(404);
        }

        // The questions are on the page for the attempt and for nothing else. An exam that
        // has been attempted shows its score; the form is one GET away (`?retake=1`), and
        // that GET is honoured only while a retry is actually open - the page is never
        // asked whether it may draw a question, so a typed url cannot get past the rule.
        $questionsVisible = $exam->canAttempt() && ($exam->attempts === 0 || $request->boolean('retake'));

        return view('learner.exam', [
            'course' => $view,
            'exam' => $exam,
            'everyLessonDone' => $view->isCompleted(),
            'questionsVisible' => $questionsVisible,
        ]);
    }

    public function attempt(Request $request, string $course): RedirectResponse
    {
        $courseId = Id::fromString($course);
        $learner = Id::fromString((string) $request->user('trainee')?->getAuthIdentifier());
        $enrollment = $this->courses->enrollment($learner, $courseId);

        if ($enrollment === null) {
            abort(404);
        }

        try {
            $this->events->dispatch(new QuizAttemptRequested(
                Id::generate(),
                $this->clock->now(),
                $enrollment,
                Attempt::EXAM,
                $courseId,
                self::answers($request),
            ));
        } catch (DomainRuleViolation $refusal) {
            return $this->redirects
                ->route('learner.exam.show', ['course' => $course])
                ->withErrors(['quiz' => $this->errors->refusal($refusal)->message]);
        }

        // The exam is the end of a chain two contexts long: the enrollment completes, the
        // certificate is issued for it, and both facts are published before the page the
        // trainee is about to see. A pass that shows no certificate is the bug this
        // prevents.
        $this->outbox->certificate();

        return $this->redirects->route('learner.exam.show', ['course' => $course]);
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
}
