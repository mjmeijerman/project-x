{{--
    The specimen, embedded as two documents of its own.

    One route returns the shell page and nothing else (`filament/appearance-specimen-frame`),
    and this view points two frames at it: 375 px and 1280 px, the narrow phone the shell's
    own media query folds at and the width a learner's laptop actually uses. Two widths,
    because the preview's other half of the lie was that a layout was approved at whatever
    size the admin's window happened to be.

    The draft travels as data, not as markup rendered here. The payload element is a
    `<noscript>`: with scripting on, the browser keeps everything inside it as one text node
    and parses none of it, so the shell's stylesheet that the sheet carries stays text in this
    page and never a rule applied to it - and the sheet's own `<script>` tags arrive at the
    frame intact instead of closing a `<script>` payload early. That is the promise
    `x-theme-tokens`' `scope` makes for the token block, kept one level up: a draft may
    repaint the preview and nothing around it.

    On every Livewire update the payload has already been re-rendered with the values in the
    form, so the script below only has to hand it to the frames. No save, no request of its
    own, no reload of the admin's page (ADR-0007).
--}}
@php
    // The two viewports a learner's screen actually has. Written here and not in the sheet,
    // because a width is a property of the frame, not of the page inside it.
    $widths = [375, 1280];
@endphp

<div data-specimen-frames="{{ $mode }}" class="specimen-frames">
    <noscript class="appearance-specimen-sheet">@include('filament.appearance-specimen', [
        'tokens' => $tokens,
        'mode' => $mode,
        'label' => $label,
        'logoUrl' => $logoUrl,
    ])</noscript>

    @foreach ($widths as $width)
        <figure class="specimen-frame">
            <figcaption>{{ __('panel.specimen.frame_width', ['width' => $width]) }}</figcaption>
            <div class="specimen-frame-window">
                <iframe
                    src="{{ route('appearance.specimen', ['mode' => $mode]) }}"
                    width="{{ $width }}"
                    height="760"
                    data-specimen-width="{{ $width }}"
                    title="{{ __('panel.specimen.frame_title', ['width' => $width]) }}"
                ></iframe>
            </div>
        </figure>
    @endforeach

    <style>
        .specimen-frames { display: grid; gap: 1rem; }

        .specimen-frame { margin: 0; }

        .specimen-frame figcaption {
            font-size: .75rem;
            font-weight: 600;
            letter-spacing: .05em;
            text-transform: uppercase;
            opacity: .7;
        }

        /* A frame is as wide as the viewport it shows, so the panel scrolls to it instead
           of squeezing it: a shrunken frame would show a width nobody has. */
        .specimen-frame-window { overflow-x: auto; margin-top: .35rem; }

        .specimen-frame iframe {
            display: block;
            border: 1px solid var(--vakproef-border);
            background: var(--vakproef-bg);
        }
    </style>

    <script>
        (function () {
            // One push function on `window`: this block is re-rendered on every live update,
            // and a second copy of the hook would post the draft to the frames twice.
            window.vakproefSpecimenPush = window.vakproefSpecimenPush || function () {
                // Each tab owns a payload and two frames; the visible one is the only one an
                // admin is looking at, but both are rendered and both are kept in step.
                Array.prototype.forEach.call(document.querySelectorAll('[data-specimen-frames]'), function (host) {
                    var sheet = host.querySelector('.appearance-specimen-sheet');

                    if (! sheet) { return; }

                    var message = { type: 'vakproef:specimen', sheet: sheet.textContent };

                    Array.prototype.forEach.call(host.querySelectorAll('iframe[data-specimen-width]'), function (frame) {
                        if (frame.contentWindow) { frame.contentWindow.postMessage(message, window.location.origin); }
                    });
                });
            };

            if (window.vakproefSpecimenBound) { return; }

            window.vakproefSpecimenBound = true;

            // A frame that finished loading after the last update asks for the draft itself:
            // otherwise it would sit there showing the saved palette until the next keystroke.
            window.addEventListener('message', function (event) {
                if (event.origin !== window.location.origin) { return; }

                if (event.data && event.data.type === 'vakproef:specimen:ready') { window.vakproefSpecimenPush(); }
            });

            document.addEventListener('livewire:init', function () {
                if (! window.Livewire || ! window.Livewire.hook) { return; }

                // Every update ends here: the payload above has just been re-rendered with the
                // values in the form, and the frames are handed them before the next paint.
                window.Livewire.hook('morphed', function () { window.vakproefSpecimenPush(); });
            });
        })();
    </script>
</div>
