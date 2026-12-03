@extends('layouts.learner')

@section('title', $course->title)

@section('content')
    <p class="meta"><a href="{{ route('learner.courses.index') }}">{{ __('trainee.courses.back') }}</a></p>
    <h1>{{ $course->title }}</h1>
    <p class="lede">{{ __('trainee.courses.progress', ['done' => $course->completedCount, 'total' => $course->lessonCount()]) }}</p>

    <div class="progress"><span style="width: {{ $course->lessonCount() === 0 ? 0 : (int) round($course->completedCount / $course->lessonCount() * 100) }}%"></span></div>

    @if ($course->isCompleted())
        <p class="alert">{{ __('trainee.courses.completed') }}</p>
    @endif

    <div class="card">
        <ol class="lessons">
            @foreach ($course->lessons as $lesson)
                <li>
                    <span class="lesson-title">{{ $lesson->position }}. {{ $lesson->title }}</span>

                    @if ($lesson->completed)
                        <span class="done">{{ __('trainee.courses.done') }}</span>
                    @else
                        <form method="POST" action="{{ route('learner.lessons.complete', ['course' => $course->courseId, 'lesson' => $lesson->lessonId]) }}">
                            @csrf
                            <button class="primary" type="submit">{{ __('trainee.courses.mark_done') }}</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ol>
    </div>
@endsection
