{{--
    The specimen as a document: the shell page, with no panel in it.

    Returned by AppearanceSpecimenController and loaded by the settings page in an <iframe>,
    which is what makes the preview honest twice over. Filament's preflight, its font stack
    and its `:root` variables stop at the frame's edge, so they cannot paint a shell they do
    not own; and the shell's own rules - `.vp`, scoped to `#appearance-preview` - stop there
    too, so the panel around the frame is never repainted by a draft (ADR-0007).

    The page inside is the *real* one: `filament/appearance-specimen` is the sheet the site's
    own components render, and the stylesheet is `x-shell.styles`, exactly as a learner page
    loads it. There is no second renderer in here to drift.

    Nothing here is saved. The tokens are the ones the instance renders with now; the draft
    the admin is typing arrives as a message from the panel, and this document replaces its
    own sheet with it - no request, no reload.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('panel.specimen.title', ['mode' => $label]) }}</title>
    {{-- The frame's own plumbing and nothing more: the sheet brings the shell's stylesheet,
         because a frame that added one of its own would be the second design system this
         preview exists to not have. --}}
    <style>
        html, body { margin: 0; padding: 0; }
    </style>
</head>
<body>
    @include('filament.appearance-specimen', [
        'tokens' => $tokens,
        'mode' => $mode,
        'label' => $label,
        'logoUrl' => $logoUrl,
    ])

    <script>
        (function () {
            // The panel's draft, as the sheet markup it already rendered once: swapped in
            // whole, because a colour is not the only thing a draft changes - the value
            // printed beside each swatch has to move with it.
            var swap = function (sheet) {
                var current = document.getElementById('appearance-preview');

                if (current) { current.outerHTML = sheet; }
            };

            window.addEventListener('message', function (event) {
                if (event.origin !== window.location.origin) { return; }

                var data = event.data;

                if (! data || data.type !== 'vakproef:specimen' || typeof data.sheet !== 'string') { return; }

                swap(data.sheet);
            });

            // "I am ready": the panel only knows about this document once it has loaded, and
            // a frame that arrived after the last push would otherwise show the saved palette
            // until the next keystroke.
            if (window.parent !== window) {
                window.parent.postMessage({ type: 'vakproef:specimen:ready' }, window.location.origin);
            }
        })();
    </script>
</body>
</html>
