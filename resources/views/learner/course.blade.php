@extends('layouts.learner')

@section('title', $course->title)

@section('content')
    @php($total = $course->lessonCount())
    @php($done = $course->completedCount)
    {{-- The course is a list, not a document: every lesson has its own page, and this is
         the map of it. Which lessons can be pressed comes from the course's own order rule
         (`LessonSequence`, reached through the projection), never from a comparison here -
         the aggregate refuses the same move, so the list is the picture of the rule. --}}

    <x-shell.head
        :title="$course->title"
        :lede="$summary !== '' ? $summary : null"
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

    <x-shell.lesson-index
        :course="$course"
        :titles="$titles"
        :scores="$scores"
        :exam="$exam !== null && ! $exam->isEmpty()"
        :exam-open="$course->isCompleted()"
    />

    {{-- One primary action per screen: the way into the lesson this learner is on. The
         list above is the tour, this is the door. --}}
    @php($entry = $course->currentLesson() ?? ($course->lessons[0] ?? null))

    @if ($entry !== null)
        <div class="actions">
            <x-shell.button :href="route('learner.lessons.show', ['course' => $course->courseId, 'lesson' => $entry->position])">
                {{ match (true) {
                    $course->isCompleted() => __('trainee.courses.review'),
                    $done === 0 => __('trainee.courses.start'),
                    default => __('trainee.courses.continue'),
                } }}
            </x-shell.button>
        </div>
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
