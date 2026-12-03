{{--
    The shell's button, in the two weights the design has.

    `primary` is the one thing this screen is for; `secondary` is everything else. One
    primary per screen is the rule the pages follow (and a test keeps them to it): a page
    with three green buttons has no next step, it has three guesses.
--}}
@props(['href' => null, 'variant' => 'primary', 'type' => 'submit', 'name' => null, 'value' => null])

@php($classes = 'button button--'.($variant === 'primary' ? 'primary' : 'secondary'))

@if ($href !== null)
    <a {{ $attributes->merge(['class' => $classes, 'href' => $href]) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['class' => $classes, 'type' => $type]) }}@if ($name !== null) name="{{ $name }}"@endif @if ($value !== null) value="{{ $value }}"@endif>{{ $slot }}</button>
@endif
