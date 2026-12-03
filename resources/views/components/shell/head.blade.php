{{--
    The top of a learner page: the way back, the one h1, and the sentence under it.

    A page with two headings reads like two pages, and a screen reader's outline is the
    first thing a person uses to decide whether this is the page they asked for. So the
    h1 lives here, once per page, and pages never type one themselves.
--}}
@props(['title', 'lede' => null, 'back' => null, 'backLabel' => null])

<div class="page-head">
    @if ($back !== null)
        <p class="meta back"><a href="{{ $back }}">&larr; {{ $backLabel }}</a></p>
    @endif

    <h1>{{ $title }}</h1>

    @if ($lede !== null)
        <p class="lede">{{ $lede }}</p>
    @endif
</div>
