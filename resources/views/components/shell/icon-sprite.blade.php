{{--
    The one sprite of the shell: every glyph the interface draws, in one place, once per
    page.

    The icon rule says an icon, not a character and not a picture per page. Two things
    follow, and both are what this file is for:

    - No emoji and no symbol characters (`🔒`, `✓`): those are drawn by the visitor's font,
      so the same lock is a colour cartoon on one machine and a missing box on a device
      with no emoji font, and no stylesheet can size or colour them.
    - No inline `<svg>` per use: the paths live here and every control points at them with
      `<use>`, so twenty lesson rows cost one copy of the lock and the icon cannot drift
      between two pages.

    `@once` is the whole mechanism: the first `<x-shell.icon>` on a page renders the sprite,
    the rest of them only reference it. The sprite is a zero-sized absolutely positioned
    `<svg>` (not `display: none`, which breaks `<use>` in a browser that decides not to
    render the referenced tree), so it takes no room in a flex row.

    Geometry is inherited, not repeated: `<x-shell.icon>` puts `fill`, `stroke` and the
    stroke width on the `<svg>` it renders, and the shapes below inherit them. That is why
    no symbol here carries a colour - an icon is `currentColor` by construction, so light,
    dark and every instance's brand reach it without a second copy.
--}}
@once
    <svg data-icon-sprite xmlns="http://www.w3.org/2000/svg" style="position: absolute; width: 0; height: 0; overflow: hidden;" aria-hidden="true" focusable="false">
        {{-- The language switch: a world, because a language is not a country you can draw. --}}
        <symbol id="vp-icon-globe" viewBox="0 0 24 24">
            <circle cx="12" cy="12" r="9" />
            <ellipse cx="12" cy="12" rx="4" ry="9" />
            <path d="M3.2 9h17.6M3.2 15h17.6" />
        </symbol>

        {{-- The palette switch's own label: a half-lit disc, the shape every editor uses
             for "appearance". --}}
        <symbol id="vp-icon-contrast" viewBox="0 0 24 24">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 3a9 9 0 0 1 0 18Z" fill="currentColor" />
        </symbol>

        <symbol id="vp-icon-sun" viewBox="0 0 24 24">
            <circle cx="12" cy="12" r="4" />
            <path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.2 5.2l1.4 1.4M17.4 17.4l1.4 1.4M18.8 5.2l-1.4 1.4M6.6 17.4l-1.4 1.4" />
        </symbol>

        <symbol id="vp-icon-moon" viewBox="0 0 24 24">
            <path d="M20 14.6A8.6 8.6 0 1 1 9.4 4a6.9 6.9 0 0 0 10.6 10.6Z" />
        </symbol>

        {{-- "Your device decides": a screen, because the third state is the visitor's own
             machine and not a third palette of ours. --}}
        <symbol id="vp-icon-device" viewBox="0 0 24 24">
            <rect x="3" y="4.5" width="18" height="12" rx="2" />
            <path d="M8.5 20h7M12 16.5V20" />
        </symbol>

        <symbol id="vp-icon-eye" viewBox="0 0 24 24">
            <path d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12Z" />
            <circle cx="12" cy="12" r="3" />
        </symbol>

        <symbol id="vp-icon-eye-off" viewBox="0 0 24 24">
            <path d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12Z" />
            <circle cx="12" cy="12" r="3" />
            <path d="M4 20 20 4" />
        </symbol>

        <symbol id="vp-icon-lock" viewBox="0 0 24 24">
            <rect x="4.5" y="10.5" width="15" height="9.5" rx="2" />
            <path d="M8 10.5V7.5a4 4 0 0 1 8 0v3" />
        </symbol>

        <symbol id="vp-icon-check" viewBox="0 0 24 24">
            <path d="M4.5 12.5 9.5 17.5 19.5 6.5" />
        </symbol>

        {{-- The folded lesson list's state: points along the reading direction when the
             list is closed, turns down when it is open. --}}
        <symbol id="vp-icon-chevron" viewBox="0 0 24 24">
            <path d="M9 5.5 15.5 12 9 18.5" />
        </symbol>

        {{-- The way around the learner shell: a list of courses, a certificate, the door
             out, and the mark that says a link opens a tab. Four universal meanings, so a
             signed-in visitor gets four boxes in the bar instead of three words that push
             the preferences around. --}}
        <symbol id="vp-icon-list" viewBox="0 0 24 24">
            <path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01" />
        </symbol>
        <symbol id="vp-icon-certificate" viewBox="0 0 24 24">
            <path d="M5 4h14v11a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4Z" />
            <path d="M8.5 8h7M8.5 11.5h4" />
            <path d="M10 17v4l2-1.4 2 1.4v-4" />
        </symbol>
        <symbol id="vp-icon-logout" viewBox="0 0 24 24">
            <path d="M15 5h4v14h-4" />
            <path d="M11 8.5 14.5 12 11 15.5" />
            <path d="M4 12h10" />
        </symbol>
        <symbol id="vp-icon-external" viewBox="0 0 24 24">
            <path d="M13 5h6v6" />
            <path d="M19 5l-7 7" />
            <path d="M18 14v4a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h4" />
        </symbol>
    </svg>
@endonce
