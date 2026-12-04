<?php

declare(strict_types=1);

namespace App\Http\Controllers\Learner;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Vakproef\Enrollment\Application\Query\LearnerCourse;
use Vakproef\Enrollment\Application\Query\LearnerCourses;
use Vakproef\Enrollment\Application\Query\LearnerLesson;
use Vakproef\Enrollment\Application\Query\ReadCourseMaterial;
use Vakproef\Enrollment\Application\Query\ReadLessonChecklist;
use Vakproef\Enrollment\Application\Query\ReadQuiz;
use Vakproef\Enrollment\Domain\Exception\LessonOutOfOrder;
use Vakproef\Shared\Application\Exception\DomainErrorPresenter;
use Vakproef\Shared\Domain\Id;

/**
 * One lesson on one page, at /mijn-cursussen/{course}/les/{position}.
 *
 * The url names a position in the curriculum, not a lesson id: a course is a road, and
 * "les 3" is how a trainee talks about it. Whether that position may be opened is not
 * decided here - the projection already asked `LessonSequence` for every lesson, and the
 * page reads its verdict. A lesson that is not open is refused with the same sentence and
 * the same exception the aggregate refuses a write with, so a typed url and a pressed
 * button cannot disagree.
 *
 * A lesson of a course this learner does not hold stays a 404: 403 would say the course
 * exists, and a stranger learns nothing about somebody else's course.
 */
final readonly class LearnerLessonController
{
    public function __construct(
        private LearnerCourses $courses,
        private ReadCourseMaterial $material,
        private ReadLessonChecklist $checklists,
        private ReadQuiz $quizzes,
        private DomainErrorPresenter $errors,
    ) {}

    public function show(Request $request, string $course, string $lesson): View|Response
    {
        $courseId = Id::fromString($course);
        $learner = Id::fromString((string) $request->user('trainee')?->getAuthIdentifier());
        $view = $this->courses->course($learner, $courseId);
        $enrollment = $this->courses->enrollment($learner, $courseId);

        if ($view === null || $enrollment === null) {
            abort(404);
        }

        $entry = $view->lessonAt((int) $lesson);

        // A position the curriculum does not have is not a page: the course is shorter
        // than the url says, and guessing which lesson was meant would be a second rule.
        if ($entry === null) {
            abort(404);
        }

        $lessonTitles = [];

        foreach ($view->lessons as $candidate) {
            $lessonTitles[$candidate->lessonId] = $candidate->title;
        }

        $material = $this->material->course($courseId, $view->title, $lessonTitles, app()->getLocale());

        // The translated titles the index shows: the curriculum carries the one Catalog
        // shipped, the content projection has the reader's language. One list, one name
        // per lesson, on every page that shows the list.
        $titles = [];

        foreach ($view->lessons as $candidate) {
            $titles[$candidate->lessonId] = $material->lesson($candidate->lessonId)->title ?? $candidate->title;
        }

        if ($entry->isLocked()) {
            return $this->refused($view, $entry, $titles);
        }

        $lessonId = Id::fromString($entry->lessonId);
        $lessonMaterial = $material->lesson($entry->lessonId);

        // The checklist is one thing: the items this lesson's body carries, with this
        // learner's own ticks in them, and the body with those lines taken out - the page
        // draws the boxes, so the markdown does not draw a read-only copy underneath.
        $checklist = $this->checklists->for($enrollment, $entry->lessonId, $lessonMaterial->body ?? '');

        return view('learner.lesson', [
            'course' => $view,
            'lesson' => $entry,
            'titles' => $titles,
            'material' => $lessonMaterial,
            'checklist' => $checklist,
            'quiz' => $this->quizzes->lessonQuiz($enrollment, $courseId, $lessonId, app()->getLocale()),
            'feedback' => $this->quizzes->lessonFeedback($enrollment, $courseId, $lessonId, app()->getLocale()),
            'scores' => $this->quizzes->lessonScores($enrollment),
            'exam' => $this->quizzes->finalExam($enrollment, $courseId, app()->getLocale()),
        ]);
    }

    /**
     * The refusal is a page, not a redirect: the url a trainee typed stays in the bar, and
     * the sentence names the lesson that is holding this one up together with the lesson
     * that is open. The status is 403 - the course is theirs, this lesson is not open yet.
     *
     * @param  array<string, string>  $titles
     */
    private function refused(LearnerCourse $course, LearnerLesson $entry, array $titles): Response
    {
        $open = $course->currentLesson();

        // The blocker's name as the index shows it, falling back to the one the order rule
        // produced: a sentence always names something, even on a projection that lagged.
        $blocker = $entry->waitingForLessonId === null ? null : $course->lessonById($entry->waitingForLessonId);
        $name = $blocker === null ? (string) $entry->waitingFor : ($titles[$blocker->lessonId] ?? $blocker->title);
        $sentence = $this->errors->refusal(
            LessonOutOfOrder::behind(Id::fromString($course->courseId), Id::fromString($entry->lessonId), $name),
        )->message;

        return response()->view('learner.lesson-refused', [
            'course' => $course,
            'lesson' => $entry,
            'sentence' => $sentence,
            'open' => $open,
            'openTitle' => $open === null ? null : ($titles[$open->lessonId] ?? $open->title),
        ], 403);
    }
}
