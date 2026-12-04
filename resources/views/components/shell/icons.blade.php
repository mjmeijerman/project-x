{{--
    The icon links a browser reads, in the three states the instance can be in.

    One list, decided by PublicIcon and never by this template: an uploaded favicon, else
    the logo's contained square renditions, else the shipped icon. The defect this
    replaces was the view guessing - it emitted a hand-written set of sizes, so the tab
    showed the wordmark while the bookmark showed nothing.

    No `.ico` of our own: an .ico needs a second encoder and every browser with a
    `<link rel="icon">` reads PNG. `favicon.ico` only appears when there is nothing
    uploaded at all, because a server that answers 404 for /favicon.ico shows a blank tab.

    @var list<array{rel: string, type: string, sizes: string|null, href: string}> $links
--}}
@props(['links' => []])

@foreach ($links as $link)
    <link
        rel="{{ $link['rel'] }}"
        type="{{ $link['type'] }}"
        @if ($link['sizes'] !== null) sizes="{{ $link['sizes'] }}" @endif
        href="{{ $link['href'] }}"
    >
@endforeach
