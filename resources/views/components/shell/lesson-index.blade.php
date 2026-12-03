{{--
    The course, as the list a trainee walks it: every lesson in curriculum order, and the
    exam as the last door.

    Three states, and the list decides none of them. `LearnerCourse` carries what
    `LessonSequence` answered - done, open, or waiting - so a lesson that is not open is
    plain text with a lock and the sentence naming the lesson it waits for. Not a disabled
    anchor and not a link that answers 403: something that cannot be pressed at all.

    The lesson you are on carries `aria-current="page"`, so a screen reader says where in
    the course this page sits without reading the whole list.
--}}
@props([
    'course',
    'titles' => [],
    'scores' => [],
    'currentId' => null,
    'exam' => false,
    'examOpen' => false,
])

@php($name = static fn ($entry): string => $titles[$entry->lessonId] ?? $entry->title)

<nav class="lesson-index" aria-label="{{ __('trainee.courses.lessons') }}">
    <ol>
        @foreach ($course->lessons as $entry)
            @php($isCurrent = $currentId !== null && $entry->lessonId === $currentId)

            <li>
                @if ($entry->isLocked())
                    {{-- The blocker's name as this list shows it, never an index comparison:
                         the order rule already said which lesson that is and where it sits. --}}
                    @php($blocker = $entry->waitingForLessonId === null ? null : $course->lessonById($entry->waitingForLessonId))
                    @php($blockerName = $blocker === null ? (string) $entry->waitingFor : ($titles[$blocker->lessonId] ?? $blocker->title))

                    <span class="index-row index-row--locked">
                        <span class="index-number">{{ $entry->position }}.</span>
                        <span class="index-title">{{ $name($entry) }}</span>
                        <span class="lock" aria-hidden="true">🔒</span>
                        <span class="meta">{{ __('trainee.quiz.locked_lesson', ['lesson' => $entry->waitingForPosition.'. '.$blockerName]) }}</span>
                    </span>
                @else
                    <a
                        class="index-row"
                        href="{{ route('learner.lessons.show', ['course' => $course->courseId, 'lesson' => $entry->position]) }}"
                        @if ($isCurrent) aria-current="page" @endif
                    >
                        <span class="index-number">{{ $entry->position }}.</span>
                        <span class="index-title">{{ $name($entry) }}</span>

                        @if ($entry->completed)
                            <span class="check" aria-hidden="true">✓</span>
                            <span class="done">{{ __('trainee.courses.done') }}</span>

                            @isset($scores[$entry->lessonId])
                                <span class="meta">{{ __('trainee.quiz.score_percent', ['percent' => (int) round($scores[$entry->lessonId] / 100)]) }}</span>
                            @endisset
                        @elseif ($isCurrent)
                            <span class="now">{{ __('trainee.courses.now') }}</span>
                        @endif
                    </a>
                @endif
            </li>
        @endforeach

        @if ($exam)
            <li>
                @if ($examOpen)
                    <a class="index-row" href="{{ route('learner.exam.show', ['course' => $course->courseId]) }}">
                        <span class="index-title">{{ __('trainee.quiz.exam_title') }}</span>
                    </a>
                @else
                    <span class="index-row index-row--locked">
                        <span class="index-title">{{ __('trainee.quiz.exam_title') }}</span>
                        <span class="lock" aria-hidden="true">🔒</span>
                        <span class="meta">{{ __('trainee.quiz.exam_locked') }}</span>
                    </span>
                @endif
            </li>
        @endif
    </ol>
</nav>
