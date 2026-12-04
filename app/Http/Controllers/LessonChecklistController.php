<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Vakproef\Enrollment\Application\Query\LearnerCourses;
use Vakproef\Enrollment\Application\Query\ReadCourseMaterial;
use Vakproef\Enrollment\Domain\Checklist\ChecklistTasks;
use Vakproef\Enrollment\Domain\Event\LessonChecklistItemToggleRequested;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\DomainErrorPresenter;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

/**
 * One checkbox of a lesson's checklist, submitted as a form.
 *
 * The url names a course, a lesson by its place in the curriculum, and the item by the
 * key its own text gave it - never by its position, so the form a browser has open in a
 * tab keeps pointing at the same task after the author inserted one above it. The
 * enrollment is looked up from the session, so "tick somebody else's lesson" is not a
 * check this method performs: it is a thing the url cannot express.
 *
 * It validates and authorises nothing about the order rule itself: the aggregate refuses
 * a lesson that is not open yet, with the sentence the lesson page shows, and this method
 * only carries that sentence back to a page a trainee can read it on.
 */
final readonly class LessonChecklistController
{
    public function __construct(
        private LearnerCourses $courses,
        private ReadCourseMaterial $material,
        private EventDispatcher $events,
        private Clock $clock,
        private Redirector $redirects,
        private DomainErrorPresenter $errors,
    ) {}

    public function toggle(Request $request, string $course, string $lesson, string $item): RedirectResponse
    {
        $courseId = Id::fromString($course);
        $learner = Id::fromString((string) $request->user('trainee')?->getAuthIdentifier());
        $view = $this->courses->course($learner, $courseId);
        $enrollment = $this->courses->enrollment($learner, $courseId);

        // A course this learner does not hold is not a page and not an endpoint: the
        // same 404 a stranger gets from the lesson itself.
        if ($view === null || $enrollment === null) {
            abort(404);
        }

        $entry = $view->lessonAt((int) $lesson);

        if ($entry === null) {
            abort(404);
        }

        // The key has to be one this lesson's own text carries. A crafted key would
        // store a row nothing ever reads, and "which items exist" is the author's body,
        // not a value in a form.
        if (! $this->carries($courseId, $view->title, $entry->lessonId, $entry->title, $item)) {
            abort(404);
        }

        try {
            $this->events->dispatch(new LessonChecklistItemToggleRequested(
                Id::generate(),
                $this->clock->now(),
                $enrollment,
                Id::fromString($entry->lessonId),
                $item,
                $request->boolean('checked'),
            ));
        } catch (DomainRuleViolation $refusal) {
            // A lesson behind the order rule: the sentence on the course page, the same
            // one a typed url shows, and no tick.
            return $this->redirects
                ->route('learner.courses.show', ['course' => $course])
                ->withErrors(['checklist' => $this->errors->refusal($refusal)->message]);
        }

        // Back to the lesson, and the answer to this redirect is the page: the tick is
        // stored by now, so the checkbox a learner lands on is the one they submitted.
        return $this->redirects->route('learner.lessons.show', [
            'course' => $course,
            'lesson' => $entry->position,
        ]);
    }

    /**
     * Whether this lesson's body has an item with this key, in the reader's language.
     */
    private function carries(Id $courseId, string $courseTitle, string $lessonId, string $lessonTitle, string $item): bool
    {
        $material = $this->material->course($courseId, $courseTitle, [$lessonId => $lessonTitle], app()->getLocale());
        $lessonMaterial = $material->lesson($lessonId);

        foreach (ChecklistTasks::parse($lessonMaterial->body ?? '') as $parsed) {
            if ($parsed->key->toString() === $item) {
                return true;
            }
        }

        return false;
    }
}
