@extends('layouts.learner')

@section('title', $material->title !== '' ? $material->title : $course->title)

@section('content')
    @php($total = $course->lessonCount())
    @php($done = $course->completedCount)
    {{-- Every lesson is on this page, and the ones after the lesson somebody is on are
         closed: the title and the length stay readable, the button that would take them
         further does not appear. Which lesson that is comes from the course's own order
         rule (`LessonSequence`, reached through the projection), not from a comparison in
         this file - the aggregate refuses the same move, so hiding the button is the
         courtesy, not the rule. --}}

    <x-shell.head
        :title="$material->title !== '' ? $material->title : $course->title"
        :lede="$material->summary !== '' ? $material->summary : null"
        :back="route('learner.courses.index')"
        :back-label="__('trainee.courses.back')"
    />

    <x-shell.progress
        :done="$done"
        :total="$total"
        :label="__('trainee.courses.progress_line', ['done' => $done, 'total' => $total])"
    />

    @if ($course->isCompleted())
        <x-shell.alert>{{ __('trainee.courses.completed') }}</x-shell.alert>
    @endif

    @if ($errors->any())
        <x-shell.alert tone="error">{{ $errors->first() }}</x-shell.alert>
    @endif

    <div class="stack">
        @foreach ($course->lessons as $entry)
            @php($lessonId = $entry->lessonId)
            @php($lesson = $material->lesson($lessonId))
            @php($quiz = $quizzes[$lessonId] ?? null)
            @php($completed = $entry->completed)
            @php($isCurrent = $entry->isCurrent())
            @php($locked = $entry->isLocked())
            {{-- The lesson that holds this one up, under the same title the card above
                 shows it with: the material has the translated name, the projection has
                 the one the curriculum shipped, and they are not always the same string. --}}
            @php($blockerTitle = $entry->waitingForLessonId === null ? $entry->waitingFor : ($material->lesson($entry->waitingForLessonId)?->title ?? $entry->waitingFor))
            @php($blocker = $entry->waitingFor === null ? null : $entry->waitingForPosition.'. '.$blockerTitle)

            <section class="card lesson{{ $isCurrent ? ' current' : '' }}{{ $locked ? ' locked' : '' }}" id="les-{{ $lessonId }}">
                <div class="card-head">
                    <h2>
                        {{ $entry->position }}. {{ $lesson?->title ?? $entry->title }}
                        @if ($lesson?->minutes !== null)
                            <small class="meta">{{ __('trainee.quiz.minutes', ['minutes' => $lesson->minutes]) }}</small>
                        @endif
                    </h2>

                    @if ($completed)
                        <span class="done">{{ __('trainee.courses.done') }}</span>
                    @elseif ($locked)
                        <span class="meta">{{ __('trainee.quiz.locked_lesson', ['lesson' => $blocker]) }}</span>
                    @endif
                </div>

                @if ($lesson !== null && $lesson->objectives !== [])
                    <h3>{{ __('trainee.quiz.objectives') }}</h3>
                    <ul>
                        @foreach ($lesson->objectives as $objective)
                            <li>{{ $objective }}</li>
                        @endforeach
                    </ul>
                @endif

                @if ($lesson !== null && $lesson->body !== '')
                    <div class="lesson-body">{{ \App\Support\Markdown::html($lesson->body) }}</div>
                @endif

                @if ($lesson !== null && $lesson->doneWhen !== [])
                    <h3>{{ __('trainee.quiz.done_when') }}</h3>
                    @if ($completed)
                        {{-- Once for the whole list, never per item: the conditions below
                             stay conditions, and this is the only claim of achievement. --}}
                        <p class="done">{{ __('trainee.courses.lesson_completed') }}</p>
                    @endif
                    <ul class="checks">
                        @foreach ($lesson->doneWhen as $check)
                            <li>{{ $check }}</li>
                        @endforeach
                    </ul>
                @endif

                @php($lessonFeedback = $feedback[$lessonId] ?? [])

                @if ($lessonFeedback !== [])
                    @php($correctCount = count(array_filter($lessonFeedback, static fn ($entry): bool => $entry->correct)))
                    <x-shell.alert>{{ __('trainee.quiz.score', ['correct' => $correctCount, 'total' => count($lessonFeedback)]) }}</x-shell.alert>
                    <ol class="feedback">
                        @foreach ($lessonFeedback as $entry)
                            <li class="{{ $entry->correct ? 'feedback-good' : 'feedback-bad' }}">
                                <p>{{ $entry->prompt }} — <strong>{{ $entry->correct ? __('trainee.quiz.correct') : __('trainee.quiz.incorrect') }}</strong></p>
                                <p class="meta">{{ __('trainee.quiz.your_answer') }}: {{ $entry->chosenLabel }}</p>
                                @unless ($entry->correct)
                                    <p class="meta">{{ __('trainee.quiz.right_answer') }}: {{ $entry->correctLabel }}</p>
                                    <p>{{ $entry->explanation }}</p>
                                @endunless
                            </li>
                        @endforeach
                    </ol>
                @endif

                @if ($locked)
                    <div class="card-actions">
                        <x-shell.button variant="secondary" type="button" disabled aria-disabled="true">{{ __('trainee.quiz.locked_lesson', ['lesson' => $blocker]) }}</x-shell.button>
                    </div>
                @elseif ($quiz !== null && ! $quiz->isEmpty())
                    @unless ($completed)
                        {{-- The lesson ends in its quiz: this is the primary action of the
                             screen while this is the lesson somebody is on. --}}
                        <x-shell.quiz
                            :questions="$quiz->questions"
                            :action="route('learner.lessons.quiz', ['course' => $course->courseId, 'lesson' => $lessonId])"
                            :submit="__('trainee.quiz.submit')"
                            :variant="$isCurrent ? 'primary' : 'secondary'"
                        />
                    @endunless
                @elseif (! $completed)
                    <div class="card-actions">
                        <form method="POST" action="{{ route('learner.lessons.complete', ['course' => $course->courseId, 'lesson' => $lessonId]) }}">
                            @csrf
                            <x-shell.button :variant="$isCurrent ? 'primary' : 'secondary'">{{ __('trainee.courses.mark_done') }}</x-shell.button>
                        </form>
                    </div>
                @endif
            </section>
        @endforeach
    </div>

    @if ($exam !== null && ! $exam->isEmpty())
        <section class="card exam">
            <div class="card-head">
                <h2>{{ __('trainee.quiz.exam_title') }}</h2>

                @if ($exam->passed)
                    <span class="done">{{ __('trainee.quiz.passed') }}</span>
                @endif
            </div>

            <p class="meta">{{ __('trainee.quiz.exam_intro', ['pass_mark' => $exam->passMarkLabel()]) }}</p>

            @if ($exam->bestScoreBasisPoints !== null)
                <p class="meta">{{ __('trainee.quiz.best') }}: {{ (int) round($exam->bestScoreBasisPoints / 100) }}% &middot; {{ __('trainee.quiz.attempts') }}: {{ $exam->attempts }}</p>
            @endif

            @if ($exam->passed)
                <x-shell.alert>{{ __('trainee.quiz.passed') }}</x-shell.alert>

                <div class="card-actions">
                    <x-shell.button :href="route('learner.certificates.index')">{{ __('trainee.quiz.certificate') }}</x-shell.button>
                </div>
            @elseif (! $course->isCompleted())
                <div class="card-actions">
                    <x-shell.button variant="secondary" type="button" disabled aria-disabled="true">{{ __('trainee.quiz.exam_locked') }}</x-shell.button>
                </div>
            @else
                <div class="card-actions">
                    <x-shell.button :href="route('learner.exam.show', ['course' => $course->courseId])" variant="secondary">{{ __('trainee.quiz.exam_start') }}</x-shell.button>
                </div>
            @endif
        </section>
    @endif

    {{-- Verwijderen: the learner's own way out of a course. A details element, not a
         dialog, so it needs no javascript; the confirm names the course and says what
         survives it, because "delete" is not what happens to a certificate. --}}
    <details class="withdraw">
        <summary>{{ __('trainee.courses.withdraw') }}</summary>
        <p class="meta">{{ __('trainee.courses.withdraw_confirm', ['course' => $course->title]) }}</p>
        <form method="POST" action="{{ route('learner.courses.withdraw', ['course' => $course->courseId]) }}">
            @csrf
            <x-shell.button variant="secondary">{{ __('trainee.courses.withdraw_submit') }}</x-shell.button>
        </form>
    </details>
@endsection
