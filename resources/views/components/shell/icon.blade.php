{{--
    One glyph from the shell's sprite.

    A page draws this and gets the sprite with it (the sprite is emitted once per render,
    however many icons are on the page). The drawing itself lives in `icon-sprite`; what
    is here is the frame: 24x24, stroke `currentColor`, no fill, so an icon takes the
    colour of the word beside it in every palette and every instance's brand.

    The size and the stroke are attributes rather than stylesheet rules because they are
    inherited *through* the `<use>` shadow boundary - a shape in the sprite is a copy of a
    symbol and matches no selector of its own.

    The icon is `aria-hidden`: it is never the message. A control that shows an icon and
    nothing else carries its name in `aria-label` and its label in `title`, and the two
    are built from the same string at the call site. `data-icon` is what the shell's
    stylesheet sizes, so a call site may pass a `class` of its own without losing it.
--}}
@props(['name'])

<x-shell.icon-sprite />

<svg
    {{ $attributes }}
    data-icon="{{ $name }}"
    viewBox="0 0 24 24"
    aria-hidden="true"
    focusable="false"
    fill="none"
    stroke="currentColor"
    stroke-width="1.7"
    stroke-linecap="round"
    stroke-linejoin="round"
><use href="#vp-icon-{{ $name }}" /></svg>
