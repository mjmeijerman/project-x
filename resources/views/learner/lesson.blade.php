@extends('layouts.learner')

@section('title', $material?->title ?? $titles[$lesson->lessonId] ?? $lesson->title)

@section('content')
    @php($total = $course->lessonCount())
    @php($done = $course->completedCount)
    @php($previous = $course->lessonAt($lesson->position - 1))
    @php($next = $course->lessonAt($lesson->position + 1))
    @php($lede = __('trainee.courses.lesson_position', ['position' => $lesson->position, 'total' => $total]))
    @php($minutes = $material?->minutes)
    @php($lede = $minutes === null ? $lede : $lede.' · '.__('trainee.quiz.minutes', ['minutes' => $minutes]))
    {{-- One lesson, one page. The list on top says where this page sits in the course and
         which lesson is next; the order rule behind it is the same one the aggregate
         refuses a write with, so a lock here is a lock everywhere. --}}

    <x-shell.head
        :title="$material?->title ?? $titles[$lesson->lessonId] ?? $lesson->title"
        :lede="$lede"
        :back="route('learner.courses.show', ['course' => $course->courseId])"
        :back-label="__('trainee.courses.back_to_course')"
    />

    <x-shell.progress
        :done="$done"
        :total="$total"
        :label="__('trainee.courses.progress_line', ['done' => $done, 'total' => $total])"
    />

    @if ($errors->any())
        <x-shell.alert tone="error">{{ $errors->first() }}</x-shell.alert>
    @endif

    <x-shell.lesson-index
        :course="$course"
        :titles="$titles"
        :scores="$scores"
        :current-id="$lesson->lessonId"
        :exam="$exam !== null && ! $exam->isEmpty()"
        :exam-open="$course->isCompleted()"
    />

    <section class="card lesson current">
        @if ($lesson->completed)
            <p class="done">{{ __('trainee.courses.lesson_completed') }}</p>
        @endif

        @if ($material !== null && $material->objectives !== [])
            <h3>{{ __('trainee.quiz.objectives') }}</h3>
            <ul>
                @foreach ($material->objectives as $objective)
                    <li>{{ $objective }}</li>
                @endforeach
            </ul>
        @endif

        @if ($checklist->body !== '')
            <div class="lesson-body">{{ \App\Support\Markdown::html($checklist->body) }}</div>
        @endif

        {{-- The task items of that body, where the author wrote them, as real checkboxes
             this learner ticks. The body above was rendered without those lines: one list,
             not a tickable copy under a read-only one. --}}
        @include('trainee.checklist', [
            'checklist' => $checklist,
            'course' => $course,
            'lesson' => $lesson,
            'legend' => $material?->title ?? $titles[$lesson->lessonId] ?? $lesson->title,
        ])

        @if ($material !== null && $material->doneWhen !== [])
            <h3>{{ __('trainee.quiz.done_when') }}</h3>
            <ul class="checks">
                @foreach ($material->doneWhen as $check)
                    <li>{{ $check }}</li>
                @endforeach
            </ul>
        @endif

        {{-- The quiz, and the verdict on the attempt just made, are one block: checking
             answers lands on `#quiz`, so the sentence and the questions that earned it are
             on screen together. The block carries `scroll-margin-top` in the stylesheet so
             the anchor does not park the first line under the header. --}}
        <div class="quiz-block" id="quiz">
        @if ($feedback !== [])
            {{-- The verdict on this attempt, read from the attempt that was recorded: the
                 page says the same thing after a reload, and one sentence for the whole
                 attempt instead of a tick per question. --}}
            @php($correctCount = count(array_filter($feedback, static fn ($entry): bool => $entry->correct)))
            <x-shell.alert>{{ __('trainee.quiz.score', ['correct' => $correctCount, 'total' => count($feedback)]) }}</x-shell.alert>
            <ol class="feedback">
                @foreach ($feedback as $entry)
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

        {{-- A lesson is answered once. The quiz is the primary action of this screen
             while the lesson is open, and a finished lesson keeps the review above and
             nothing else: no radio, no submit, no second attempt that would overwrite the
             verdict on the first. --}}
        @if (! $lesson->completed && $quiz !== null && ! $quiz->isEmpty())
            <x-shell.quiz
                :questions="$quiz->questions"
                :action="route('learner.lessons.quiz', ['course' => $course->courseId, 'lesson' => $lesson->lessonId])"
                :submit="__('trainee.quiz.submit')"
            />
        @elseif (! $lesson->completed)
            <div class="card-actions">
                <form method="POST" action="{{ route('learner.lessons.complete', ['course' => $course->courseId, 'lesson' => $lesson->lessonId]) }}">
                    @csrf
                    <x-shell.button>{{ __('trainee.courses.mark_done') }}</x-shell.button>
                </form>
            </div>
        @endif
        </div>
    </section>

    {{-- Vorige always, and the way on once this lesson is done. On the last lesson "volgende
         les" has nowhere to go, so the way on is the final exam when the course has one and
         the course overview when it has not - a button that says where it goes instead of a
         dead one. An exam that is still closed says what has to happen first, in the same
         sentence the course list uses, instead of sending the learner back to the top. --}}
    @php($hasExam = $exam !== null && ! $exam->isEmpty())

    @if ($previous !== null || $lesson->completed)
        <nav class="lesson-nav" aria-label="{{ __('trainee.courses.lesson_nav') }}">
            @if ($previous !== null)
                <a class="button button--secondary" rel="prev" href="{{ route('learner.lessons.show', ['course' => $course->courseId, 'lesson' => $previous->position]) }}">
                    &larr; {{ __('trainee.courses.previous_lesson') }}
                </a>
            @endif

            @if ($lesson->completed && $next !== null)
                <a class="button button--secondary" rel="next" href="{{ route('learner.lessons.show', ['course' => $course->courseId, 'lesson' => $next->position]) }}">
                    {{ __('trainee.courses.next_lesson') }} &rarr;
                </a>
            @elseif ($lesson->completed && $hasExam && $course->isCompleted())
                <a class="button button--primary" rel="next" href="{{ route('learner.exam.show', ['course' => $course->courseId]) }}">
                    {{ __('trainee.quiz.to_exam') }} &rarr;
                </a>
            @elseif ($lesson->completed && $hasExam)
                <span class="button button--secondary" aria-disabled="true">{{ __('trainee.quiz.to_exam') }}</span>
                <p class="meta">{{ __('trainee.quiz.exam_locked') }}</p>
            @elseif ($lesson->completed)
                <a class="button button--primary" href="{{ route('learner.courses.show', ['course' => $course->courseId]) }}">
                    {{ __('trainee.courses.back_to_course') }}
                </a>
            @endif
        </nav>
    @endif
@endsection
