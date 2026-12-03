@extends('layouts.learner')

@section('title', __('trainee.quiz.exam_title'))

@section('content')
    <p class="meta"><a href="{{ route('learner.courses.show', ['course' => $course->courseId]) }}">{{ __('trainee.courses.back') }}</a></p>
    <h1>{{ $course->title }} — {{ __('trainee.quiz.exam_title') }}</h1>
    <p class="lede">{{ __('trainee.quiz.exam_intro', ['pass_mark' => $exam->passMarkLabel()]) }}</p>

    @if ($exam->bestScoreBasisPoints !== null)
        <p class="meta">
            {{ __('trainee.quiz.best') }}: {{ (int) round($exam->bestScoreBasisPoints / 100) }}%
            &middot; {{ __('trainee.quiz.attempts') }}: {{ $exam->attempts }}
        </p>
    @endif

    @if ($errors->any())
        <p class="alert alert-error">{{ $errors->first() }}</p>
    @endif

    @if ($exam->passed)
        <p class="alert">{{ __('trainee.quiz.passed') }}</p>
        <p><a href="{{ route('learner.certificates.index') }}">{{ __('trainee.quiz.certificate') }}</a></p>
    @elseif (! $everyLessonDone)
        <p class="alert">{{ __('trainee.quiz.exam_locked') }}</p>
    @elseif ($exam->retryAt !== null)
        <p class="alert">{{ __('trainee.quiz.retry_at', ['time' => $exam->retryAt]) }}</p>
    @else
        <form method="POST" action="{{ route('learner.exam.attempt', ['course' => $course->courseId]) }}">
            @csrf

            @foreach ($exam->questions as $question)
                <fieldset class="card question">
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
    @endif
@endsection
