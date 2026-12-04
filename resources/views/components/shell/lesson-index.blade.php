{{--
    The course, as the list a trainee walks it: every lesson in curriculum order, and the
    exam as the last door.

    The list folds into a native `<details>`: a twenty-lesson course would otherwise push
    the lesson the learner came for off the first screen. The summary is the position, so a
    closed list still answers "where am I" - "(12 van 20 afgerond) · nu: <titel>" on the
    course page and "Les 7 van 20 · <titel>" on a lesson page. A short course opens itself;
    nothing is stored, so opening the list is remembered by nobody and by nothing.

    Three states, and the list decides none of them. `LearnerCourse` carries what
    `LessonSequence` answered - done, open, or waiting - so a lesson that is not open is
    plain text with a lock and the rule it has to satisfy first. Not a disabled anchor and
    not a link that answers 403: something that cannot be pressed at all.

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
@php($total = $course->lessonCount())
@php($current = $currentId === null ? $course->currentLesson() : $course->lessonById($currentId))
{{-- Five lessons fit on one screen; more than that is a list to open, not a list to wade
     through before the lesson somebody asked for. --}}
@php($open = $total <= 5)

<details class="lesson-fold"{{ $open ? ' open' : '' }}>
    <summary>
        {{-- Points along the reading direction while the list is closed, turns down when it
             is open: the list says whether it is folded without a word and without the
             browser's own triangle. --}}
        <x-shell.icon name="chevron" class="fold-marker" />

        @if ($currentId !== null && $current !== null)
            {{ __('trainee.courses.lessons_here', ['position' => $current->position, 'total' => $total, 'title' => $name($current)]) }}
        @elseif ($current !== null)
            {{ __('trainee.courses.lessons_done_now', ['done' => $course->completedCount, 'total' => $total, 'title' => $name($current)]) }}
        @else
            {{ __('trainee.courses.lessons_done', ['done' => $course->completedCount, 'total' => $total]) }}
        @endif
    </summary>

    <nav class="lesson-index" aria-label="{{ __('trainee.courses.lessons') }}">
        <ol>
            @foreach ($course->lessons as $entry)
                @php($isCurrent = $currentId !== null && $entry->lessonId === $currentId)

                <li>
                    @if ($entry->isLocked())
                        {{-- The rule, not the number: every locked row used to name the same
                             lesson, so a twenty-lesson course said "wacht op les 2" twelve
                             times. How many lessons still stand in the way follows from the
                             order rule's own answer (`waitingForPosition`), never from an
                             index compared here. --}}
                        @php($behind = $entry->waitingForPosition === null ? 1 : max(1, $entry->position - $entry->waitingForPosition))

                        <span class="index-row index-row--locked">
                            <span class="index-number">{{ $entry->position }}.</span>
                            <span class="index-title">{{ $name($entry) }}</span>
                            <span class="lock"><x-shell.icon name="lock" /></span>
                            <span class="meta">
                                {{ $behind > 1
                                    ? __('trainee.quiz.locked_lessons')
                                    : __('trainee.quiz.locked_lesson') }}
                            </span>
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
                                <span class="check"><x-shell.icon name="check" /></span>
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
                            <span class="lock"><x-shell.icon name="lock" /></span>
                            <span class="meta">{{ __('trainee.quiz.exam_locked') }}</span>
                        </span>
                    @endif
                </li>
            @endif
        </ol>
    </nav>
</details>
