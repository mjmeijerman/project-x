@extends('layouts.learner')

@section('title', __('trainee.courses.lesson_locked_title'))

@section('content')
    @php($name = $titles[$lesson->lessonId] ?? $lesson->title)
    {{-- A lesson somebody asked for and may not open yet. The url they typed stays in the
         bar and the answer says why, in the order rule's own words: the sentence names the
         lesson that is holding this one up, and the way on points at the lesson that is
         actually open. Not a redirect to that lesson - a redirect would quietly answer a
         different question than the one that was asked. --}}

    <x-shell.head
        :title="__('trainee.courses.lesson_locked_title')"
        :lede="$lesson->position.'. '.$name"
        :back="route('learner.courses.show', ['course' => $course->courseId])"
        :back-label="__('trainee.courses.back_to_course')"
    />

    <x-shell.alert tone="error">{{ $sentence }}</x-shell.alert>

    @if ($open !== null)
        <div class="actions">
            <x-shell.button :href="route('learner.lessons.show', ['course' => $course->courseId, 'lesson' => $open->position])">
                {{ __('trainee.courses.open_lesson', ['lesson' => $open->position.'. '.$openTitle]) }}
            </x-shell.button>
        </div>
    @endif
@endsection
