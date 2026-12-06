{{--
    The specimen, embedded as a document of its own.

    One route returns the shell page and nothing else (`filament/appearance-specimen-frame`),
    and this view points one frame at it: the width of the column the frame is drawn in, up
    to 1280 px. One frame, because the preview's other half of the lie was that a layout was
    approved at a size no learner has - and the pair of fixed frames bought that honesty at
    the price of a page that scrolled sideways: a 1280 px document beside a ~900 px column
    puts a scrollbar under the preview and makes the panel wider than the admin's window.

    The width is left to the frame instead of written into it, so what the shell paints is
    the width it was really given: the shell's own 40rem breakpoint folds the header and the
    cards when the column is narrow, which is how the phone layout is reached here now -
    narrow the window, or open the panel on a phone. A frame that shows a width nobody has
    is the one thing this view may not do.

    The draft travels as data, not as markup rendered here. The payload element is a
    `<noscript>`: with scripting on, the browser keeps everything inside it as one text node
    and parses none of it, so the shell's stylesheet that the sheet carries stays text in this
    page and never a rule applied to it - and the sheet's own `<script>` tags arrive at the
    frame intact instead of closing a `<script>` payload early. That is the promise
    `x-theme-tokens`' `scope` makes for the token block, kept one level up: a draft may
    repaint the preview and nothing around it.

    On every Livewire update the payload has already been re-rendered with the values in the
    form, so the script below only has to hand it to the frame. No save, no request of its
    own, no reload of the admin's page (ADR-0007).
--}}
<div data-specimen-frames="{{ $mode }}" class="specimen-frames">
    <noscript class="appearance-specimen-sheet">@include('filament.appearance-specimen', [
        'tokens' => $tokens,
        'mode' => $mode,
        'label' => $label,
        'logoUrl' => $logoUrl,
    ])</noscript>

    <figure class="specimen-frame">
        <figcaption>{{ __('panel.specimen.frame_caption') }}</figcaption>
        <div class="specimen-frame-window">
            <iframe
                src="{{ route('appearance.specimen', ['mode' => $mode]) }}"
                height="760"
                data-specimen-width="page"
                title="{{ __('panel.specimen.frame_title') }}"
            ></iframe>
        </div>
    </figure>

    <style>
        .specimen-frames { display: grid; gap: 1rem; min-width: 0; }

        .specimen-frame { margin: 0; min-width: 0; }

        .specimen-frame figcaption {
            font-size: .75rem;
            font-weight: 600;
            letter-spacing: .05em;
            text-transform: uppercase;
            opacity: .7;
        }

        /* The frame is its container: `100%` of the column, never a width of its own, and
           the border inside that width so a 1 px edge cannot become the 2 px that scrolls. */
        .specimen-frame-window { margin-top: .35rem; min-width: 0; }

        .specimen-frame iframe {
            display: block;
            width: 100%;
            max-width: 1280px;
            box-sizing: border-box;
            border: 1px solid var(--vakproef-border);
            background: var(--vakproef-bg);
        }
    </style>

    <script>
        (function () {
            // One push function on `window`: this block is re-rendered on every live update,
            // and a second copy of the hook would post the draft to the frames twice.
            window.vakproefSpecimenPush = window.vakproefSpecimenPush || function () {
                // Each tab owns a payload and one frame; the visible tab is the one an admin
                // is looking at, but both are rendered and both are kept in step.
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
