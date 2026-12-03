{{--
    A line the page has to say out loud: a result, a refusal, a locked exam.

    `tone` decides the colour and nothing else, so an alert never becomes a second way
    to lay out a page.
--}}
@props(['tone' => 'success'])

<p class="alert {{ $tone === 'success' ? '' : $tone }}" role="{{ $tone === 'danger' ? 'alert' : 'status' }}">{{ $slot }}</p>
