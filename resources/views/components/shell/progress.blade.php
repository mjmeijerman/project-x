{{--
    How far a learner is, as one line of text and one bar.

    The bar is the picture and the text is the fact: a bar alone says "about half" to
    somebody looking at it and nothing at all to somebody listening.
--}}
@props(['done' => 0, 'total' => 0, 'label' => null])

@php
    $done = (int) $done;
    $total = (int) $total;
    $percent = $total === 0 ? 0 : max(0, min(100, (int) round($done / $total * 100)));
@endphp

<div class="progress-row">
    <p class="meta">{{ $label ?? __('trainee.courses.progress', ['done' => $done, 'total' => $total]) }}</p>
    <div class="progress" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $done }}">
        <span style="width: {{ $percent }}%"></span>
    </div>
</div>
