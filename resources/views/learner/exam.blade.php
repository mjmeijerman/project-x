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
    @elseif ($exam->retryAt !== null)
        <x-shell.alert>{{ __('trainee.quiz.retry_at', ['time' => $exam->retryAt]) }}</x-shell.alert>
    @else
        <div class="card">
            <x-shell.quiz
                :questions="$exam->questions"
                :action="route('learner.exam.attempt', ['course' => $course->courseId])"
                :submit="__('trainee.quiz.submit')"
            />
        </div>
    @endif
@endsection
