@extends('layouts.learner')

@section('title', __('trainee.courses.title'))

@section('content')
    <x-shell.head
        :title="__('trainee.courses.title')"
        :lede="__('trainee.shell.greeting', ['name' => $name])"
    />

    @if (session('status'))
        <x-shell.alert>{{ session('status') }}</x-shell.alert>
    @endif

    @if ($courses === [])
        <p class="empty">{{ __('trainee.courses.empty') }}</p>
    @else
        <div class="grid">
            {{-- The course that is under way carries the one primary button; the rest are
                 secondary, so the screen has a next step instead of three equal guesses. --}}
            @php($current = collect($courses)->first(fn ($course): bool => $course->completedCount < $course->lessonCount))

            @foreach ($courses as $course)
                @php($isCurrent = $current !== null && $course->courseId === $current->courseId)

                <x-shell.course-card
                    :title="$course->title"
                    :done="$course->completedCount"
                    :total="$course->lessonCount"
                    :href="route('learner.courses.show', ['course' => $course->courseId])"
                    :label="__('trainee.courses.progress_line', ['done' => $course->completedCount, 'total' => $course->lessonCount])"
                    :action="$isCurrent ? __('trainee.courses.continue') : __('trainee.courses.open')"
                    :variant="$isCurrent ? 'primary' : 'secondary'"
                    :current="$isCurrent"
                />
            @endforeach
        </div>
    @endif
@endsection
