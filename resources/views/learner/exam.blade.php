@extends('layouts.learner')

@section('title', __('trainee.quiz.exam_title'))

@section('content')
    <x-shell.head
        :title="$course->title.' — '.__('trainee.quiz.exam_title')"
        :lede="__('trainee.quiz.exam_intro', ['pass_mark' => $exam->passMarkLabel()])"
        :back="route('learner.courses.show', ['course' => $course->courseId])"
        :back-label="__('trainee.courses.back')"
    />

    @if ($exam->bestScoreBasisPoints !== null)
        <p class="meta">
            {{ __('trainee.quiz.best') }}: {{ (int) round($exam->bestScoreBasisPoints / 100) }}%
            &middot; {{ __('trainee.quiz.attempts') }}: {{ $exam->attempts }}
        </p>
    @endif

    @if ($errors->any())
        <x-shell.alert tone="error">{{ $errors->first() }}</x-shell.alert>
    @endif

    @if ($exam->passed)
        <x-shell.alert>{{ __('trainee.quiz.passed') }}</x-shell.alert>

        <div class="card-actions">
            <x-shell.button :href="route('learner.certificates.index')">{{ __('trainee.quiz.certificate') }}</x-shell.button>
        </div>
    @elseif (! $everyLessonDone)
        <x-shell.alert>{{ __('trainee.quiz.exam_locked') }}</x-shell.alert>

        <div class="card-actions">
            <x-shell.button :href="route('learner.courses.show', ['course' => $course->courseId])">
                {{ __('trainee.courses.lessons') }}
            </x-shell.button>
        </div>
    @else
        @if ($exam->attempts > 0)
            {{-- What the last attempt came to. The exam is the proof, not a study aid: a
                 question that can be read after the attempt makes the next one a lookup,
                 so the result stays and the questions wait behind the reveal below. --}}
            <x-shell.alert tone="error">{{ __('trainee.quiz.failed') }}</x-shell.alert>
        @endif

        @if ($exam->retryAt !== null)
            <x-shell.alert>{{ __('trainee.quiz.retry_at', ['time' => $exam->retryAt]) }}</x-shell.alert>
        @endif

        @if ($questionsVisible)
            <div class="card">
                <x-shell.quiz
                    :questions="$exam->questions"
                    :action="route('learner.exam.attempt', ['course' => $course->courseId])"
                    :submit="__('trainee.quiz.submit')"
                />
            </div>
        @elseif ($exam->attempts > 0 && $exam->retryAt === null)
            {{-- One GET, honoured only while a retry is actually open: the server decided
                 it, so a hand-typed url gets the same page as a pressed button. --}}
            <div class="card-actions">
                <x-shell.button :href="route('learner.exam.show', ['course' => $course->courseId, 'retake' => 1])">{{ __('trainee.quiz.retake') }}</x-shell.button>
            </div>
        @endif
    @endif
@endsection
