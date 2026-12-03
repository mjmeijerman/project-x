@extends('layouts.learner')

@section('title', $material->title !== '' ? $material->title : $course->title)

@section('content')
    <p class="meta"><a href="{{ route('learner.courses.index') }}">{{ __('trainee.courses.back') }}</a></p>
    <h1>{{ $material->title !== '' ? $material->title : $course->title }}</h1>

    @if ($material->summary !== '')
        <p class="lede">{{ $material->summary }}</p>
    @endif

    <p class="lede">{{ __('trainee.courses.progress', ['done' => $course->completedCount, 'total' => $course->lessonCount()]) }}</p>

    <div class="progress"><span style="width: {{ $course->lessonCount() === 0 ? 0 : (int) round($course->completedCount / $course->lessonCount() * 100) }}%"></span></div>

    @if ($course->isCompleted())
        <p class="alert">{{ __('trainee.courses.completed') }}</p>
    @endif

    @if ($errors->any())
        <p class="alert alert-error">{{ $errors->first() }}</p>
    @endif

    @foreach ($lessonOrder as $index => $lessonId)
        @php($lesson = $material->lesson($lessonId))
        @php($quiz = $quizzes[$lessonId] ?? null)
        @php($completed = $course->lessons[$index]->completed)

        <section class="card lesson" id="les-{{ $lessonId }}">
            <h2>
                {{ $index + 1 }}. {{ $lesson?->title ?? $course->lessons[$index]->title }}
                @if ($lesson?->minutes !== null)
                    <small class="meta">{{ __('trainee.quiz.minutes', ['minutes' => $lesson->minutes]) }}</small>
                @endif
                @if ($completed)
                    <small class="done">{{ __('trainee.courses.done') }}</small>
                @endif
            </h2>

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
                <ul class="checks">
                    @foreach ($lesson->doneWhen as $check)
                        <li>{{ $check }}</li>
                    @endforeach
                </ul>
            @endif

            @php($lessonFeedback = $feedback[$lessonId] ?? [])

            @if ($lessonFeedback !== [])
                @php($correctCount = count(array_filter($lessonFeedback, static fn ($entry): bool => $entry->correct)))
                <p class="alert">{{ __('trainee.quiz.score', ['correct' => $correctCount, 'total' => count($lessonFeedback)]) }}</p>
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

            @if ($quiz !== null && ! $quiz->isEmpty())
                @unless ($completed)
                    <form method="POST" action="{{ route('learner.lessons.quiz', ['course' => $course->courseId, 'lesson' => $lessonId]) }}">
                        @csrf
                        <h3>{{ __('trainee.quiz.lesson_questions') }}</h3>

                        @foreach ($quiz->questions as $question)
                            <fieldset class="question">
                                <legend>{{ $question->position }}. {{ $question->prompt }}</legend>

                                @foreach ($question->options as $option)
                                    <label class="option">
                                        <input type="radio" name="answers[{{ $question->id }}]" value="{{ $option->id }}" required>
                                        {{ $option->label }}
                                    </label>
                                @endforeach
                            </fieldset>
                        @endforeach

                        <button class="primary" type="submit">{{ __('trainee.quiz.submit') }}</button>
                    </form>
                @endunless
            @elseif (! $completed)
                <form method="POST" action="{{ route('learner.lessons.complete', ['course' => $course->courseId, 'lesson' => $lessonId]) }}">
                    @csrf
                    <button class="primary" type="submit">{{ __('trainee.courses.mark_done') }}</button>
                </form>
            @endif
        </section>
    @endforeach

    @if ($exam !== null && ! $exam->isEmpty())
        <section class="card exam">
            <h2>{{ __('trainee.quiz.exam_title') }}</h2>
            <p>{{ __('trainee.quiz.exam_intro', ['pass_mark' => $exam->passMarkLabel()]) }}</p>

            @if ($exam->bestScoreBasisPoints !== null)
                <p class="meta">{{ __('trainee.quiz.best') }}: {{ (int) round($exam->bestScoreBasisPoints / 100) }}% &middot; {{ __('trainee.quiz.attempts') }}: {{ $exam->attempts }}</p>
            @endif

            @if ($exam->passed)
                <p class="alert">{{ __('trainee.quiz.passed') }}</p>
                <p><a href="{{ route('learner.certificates.index') }}">{{ __('trainee.quiz.certificate') }}</a></p>
            @else
                <p><a class="primary" href="{{ route('learner.exam.show', ['course' => $course->courseId]) }}">{{ __('trainee.quiz.exam_start') }}</a></p>
            @endif
        </section>
    @endif
@endsection
