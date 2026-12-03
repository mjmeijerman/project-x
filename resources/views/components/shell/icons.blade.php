{{--
    The icon renditions, or nothing at all when the instance has no logo.

    A logo that appears everywhere except the tab is the defect this pins (6f): the files
    are already produced at 32, 96 and 180 pixels high, so the head links to the
    renditions that exist and a browser asking for an apple-touch-icon gets a real one
    instead of a 404 nobody sees. A rendition that was never written (a logo smaller than
    180px) is simply left out rather than upscaled.
--}}
@props(['icons' => []])

@php
    // A logo smaller than 180px has no rendition at that height, so "all of them" is the
    // test that matters here, not "the array is empty".
    $available = array_filter($icons, static fn (?string $url): bool => $url !== null);
@endphp

@if ($available === [])
    {{-- No logo, no upscaled fake: the shipped icon, so the tab is never blank and the
         server is never asked for /favicon.ico that nobody uploaded. --}}
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
@endif

@foreach ($icons as $height => $url)
    @continue($url === null)
    <link rel="{{ $height === 180 ? 'apple-touch-icon' : 'icon' }}" type="image/png" sizes="{{ $height }}x{{ $height }}" href="{{ $url }}">
@endforeach
