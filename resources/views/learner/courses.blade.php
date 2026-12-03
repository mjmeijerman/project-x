@extends('layouts.learner')

@section('title', __('trainee.courses.title'))

@section('content')
    <h1>{{ __('trainee.courses.title') }}</h1>
    <p class="lede">{{ __('trainee.shell.greeting', ['name' => $name]) }}</p>

    @if ($courses === [])
        <p class="empty">{{ __('trainee.courses.empty') }}</p>
    @else
        @foreach ($courses as $course)
            <div class="card">
                <h2><a href="{{ route('learner.courses.show', ['course' => $course->courseId]) }}">{{ $course->title }}</a></h2>
                <p class="meta">{{ __('trainee.courses.progress', ['done' => $course->completedCount, 'total' => $course->lessonCount]) }}</p>
                <div class="progress"><span style="width: {{ $course->lessonCount === 0 ? 0 : (int) round($course->completedCount / $course->lessonCount * 100) }}%"></span></div>
                <a href="{{ route('learner.courses.show', ['course' => $course->courseId]) }}">{{ __('trainee.courses.open') }}</a>
            </div>
        @endforeach
    @endif
@endsection
