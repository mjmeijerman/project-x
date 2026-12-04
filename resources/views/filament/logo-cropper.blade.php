{{--
    The logo cropper: browser-side cropping, with the renditions shown before anything is
    uploaded.

    Why it exists: a logo is the one brand token a visitor sees at four sizes at once -
    the bar, the tab, a mail header - and until now the server centre-cropped whatever was
    uploaded, so a wide logo with the wordmark off to one side lost it without anyone
    choosing that.

    What it does, and why it is this small: the panel's upload field already runs FilePond,
    which processes whatever the browser's file input reports. This script listens in the
    capture phase on that input, keeps the chosen file from reaching FilePond, and
    re-dispatches it as the cropped PNG once the admin is happy. No second upload path, no
    new route, no server-side state.

    The rules that make it usable rather than only clever:
    - zoom 10% to 400%, with the wheel, two fingers, the slider or "fit", so a logo can be
      made smaller than the frame. Below fit the frame is filled with the *site background
      token of the mode being previewed*, live, which is what gets saved: a small logo on a
      coloured field looks like the field it will sit on, not like a grey rectangle.
    - the frame is always visible: a light line inside a dark one, so it reads on a white
      logo and on a black one, with the rule of thirds and a live pixel readout.
    - the three renditions are drawn from the same crop, so the site's bar and a mail
      header are previews and not promises. The tab icon is not one of them: a favicon is
      a square of its own and has its own control (`current-icon.blade.php`), and a 4:1
      crop shown as a tab icon was the promise nobody could keep.

    No colour literal anywhere: every surface and every label comes from the tokens in
    force, scoped to this element, and `data-theme` is kept in step with the panel's own
    mode so the cropper is dark on a dark page and light on a light one.
--}}
@php
    $mode = $mode ?? 'light';
@endphp
<div
    id="logo-cropper"
    data-crop-ratio="4"
    data-size="{{ __('panel.cropper.size') }}"
    hidden
>
    <x-theme-tokens :tokens="$tokens" :media="false" :scope="'#logo-cropper'" />

    <div role="dialog" aria-modal="true" aria-label="{{ __('panel.cropper.title') }}" class="cropper-dialog">
        <p class="cropper-help">{{ __('panel.cropper.help') }}</p>

        <div class="cropper-layout">
            <div class="cropper-stage">
                <canvas class="cropper-canvas" width="960" height="600" tabindex="0" aria-label="{{ __('panel.cropper.size') }}"></canvas>
                <p class="cropper-size" aria-live="polite"></p>
            </div>

            <div class="cropper-side">
                <label class="cropper-zoom">
                    <span>{{ __('panel.cropper.zoom') }}</span>
                    <input type="range" min="10" max="400" step="1" value="100">
                    <output class="cropper-zoom-value">100%</output>
                </label>

                <button type="button" class="cropper-fit">{{ __('panel.cropper.fit') }}</button>

                <p class="cropper-hint">{{ __('panel.cropper.nudge') }}</p>
                <p class="cropper-out-zoom">{{ __('panel.cropper.out_zoom') }}</p>

                <h3>{{ __('panel.cropper.renditions') }}</h3>

                <ul class="cropper-renditions">
                    <li>
                        <span>{{ __('panel.cropper.rendition_header') }}</span>
                        <canvas data-rendition="header" width="480" height="104"></canvas>
                    </li>
                    <li>
                        <span>{{ __('panel.cropper.rendition_panel') }}</span>
                        <canvas data-rendition="panel" width="480" height="104"></canvas>
                    </li>
                    <li>
                        <span>{{ __('panel.cropper.rendition_mail') }}</span>
                        <canvas data-rendition="mail" width="480" height="120"></canvas>
                    </li>
                </ul>
            </div>
        </div>

        <div class="cropper-actions">
            <button type="button" class="cropper-cancel">{{ __('panel.cropper.cancel') }}</button>
            <button type="button" class="cropper-use">{{ __('panel.cropper.use') }}</button>
        </div>
    </div>
</div>

<style>
    /* Every surface below is a token, so the dialog follows the mode it is opened in: the
       panel's own grey scale is one fixed palette and a modal built from it was a bright
       rectangle on a dark page. The workbench the image sits on is one mix of the text and
       the page colour, which is why it reads as a stage in both modes. */
    #logo-cropper { position: fixed; inset: 0; z-index: 50; display: flex; align-items: center; justify-content: center; padding: 1rem; overflow: auto; background: color-mix(in srgb, var(--vakproef-bg) 78%, transparent); }
    #logo-cropper[hidden] { display: none; }
    #logo-cropper .cropper-dialog { background: var(--vakproef-surface); color: var(--vakproef-text); border: 1px solid var(--vakproef-border); border-radius: var(--vakproef-radius); padding: 1.25rem; width: min(64rem, 96vw); max-height: 94vh; overflow: auto; box-shadow: 0 1rem 3rem color-mix(in srgb, var(--vakproef-text) 28%, transparent); }
    #logo-cropper .cropper-help { margin: 0 0 .75rem; font-size: .9rem; }
    /* Two columns on a wide screen, one on a phone: the cropper is where a settings page
       usually starts scrolling sideways. */
    #logo-cropper .cropper-layout { display: grid; grid-template-columns: minmax(0, 3fr) minmax(14rem, 2fr); gap: 1rem; align-items: start; }
    #logo-cropper .cropper-stage { position: relative; }
    #logo-cropper .cropper-canvas { display: block; width: 100%; height: auto; border-radius: calc(var(--vakproef-radius) / 2); touch-action: none; cursor: grab; background: var(--vakproef-surface); }
    #logo-cropper .cropper-canvas:active { cursor: grabbing; }
    /* One focus ring for every control in the dialog, in the primary colour: a keyboard
       admin has to be able to see which of the two bottom buttons is about to be pressed. */
    #logo-cropper .cropper-canvas:focus-visible, #logo-cropper button:focus-visible, #logo-cropper .cropper-zoom input:focus-visible { outline: 2px solid var(--vakproef-primary); outline-offset: 2px; }
    /* Over the stage, because the stage is the canvas: a caption in the flow either
       lands above it or is scrolled out of sight, and the readout is the thing an admin
       looks at while dragging. */
    #logo-cropper .cropper-size {
        position: absolute;
        top: .6rem;
        left: .75rem;
        margin: 0;
        padding: .2rem .6rem;
        border-radius: calc(var(--vakproef-radius) / 2);
        background: color-mix(in srgb, var(--vakproef-surface) 88%, transparent);
        color: var(--vakproef-text);
        font-size: .8rem;
        font-variant-numeric: tabular-nums;
    }
    #logo-cropper .cropper-side { display: grid; gap: .5rem; font-size: .85rem; }
    #logo-cropper .cropper-zoom { display: flex; gap: .5rem; align-items: center; }
    #logo-cropper .cropper-zoom input { flex: 1; min-width: 0; }
    #logo-cropper .cropper-zoom-value { min-width: 3.5rem; text-align: right; font-variant-numeric: tabular-nums; }
    #logo-cropper .cropper-fit { justify-self: start; border-radius: calc(var(--vakproef-radius) / 2); padding: .35rem .7rem; font: inherit; font-size: .85rem; cursor: pointer; border: 1px solid var(--vakproef-border); background: transparent; color: inherit; }
    #logo-cropper .cropper-hint, #logo-cropper .cropper-out-zoom { margin: 0; color: var(--vakproef-muted); }
    #logo-cropper h3 { margin: .5rem 0 0; font-size: .8rem; letter-spacing: .05em; text-transform: uppercase; color: var(--vakproef-muted); }
    #logo-cropper .cropper-renditions { list-style: none; margin: 0; padding: 0; display: grid; gap: .6rem; }
    #logo-cropper .cropper-renditions li { display: grid; gap: .2rem; }
    #logo-cropper .cropper-renditions span { font-size: .75rem; letter-spacing: .04em; text-transform: uppercase; color: var(--vakproef-muted); }
    #logo-cropper .cropper-renditions canvas { max-width: 100%; height: auto; border: 1px solid var(--vakproef-border); border-radius: calc(var(--vakproef-radius) / 2); }
    #logo-cropper .cropper-actions { display: flex; flex-wrap: wrap; gap: .5rem; justify-content: flex-end; margin-top: 1rem; }
    #logo-cropper .cropper-actions button { border-radius: calc(var(--vakproef-radius) / 2); padding: .5rem .9rem; font: inherit; font-size: .85rem; cursor: pointer; border: 1px solid var(--vakproef-border); background: transparent; color: inherit; }
    /* The actions rule carries an element in its selector, so this one repeats it: the
       primary button was white text on a transparent background until it did. */
    #logo-cropper .cropper-actions .cropper-use { background: var(--vakproef-primary); border-color: var(--vakproef-primary); color: var(--vakproef-on-primary); font-weight: 600; }
    @media (max-width: 50rem) {
        #logo-cropper .cropper-layout { grid-template-columns: 1fr; }
        #logo-cropper .cropper-renditions { grid-template-columns: 1fr 1fr; }
    }
</style>

<script>
    (() => {
        // Bound more than once on purpose: a Livewire render can swap this subtree for a
        // fresh copy, and the marker on the root element is what keeps a second pass from
        // binding the same element twice. A stale pass cannot act either - every document
        // handler below checks that its root is still in the document.
        const boot = () => {
            const root = document.getElementById('logo-cropper');

            if (!root || root.dataset.bound === 'yes') {
                return;
            }

            root.dataset.bound = 'yes';

        const ratio = Number(root.dataset.cropRatio) || 4;
        const dialog = root.querySelector('.cropper-dialog');
        const canvas = root.querySelector('.cropper-canvas');
        const context = canvas.getContext('2d');
        const stage = root.querySelector('.cropper-stage');
        const zoomInput = root.querySelector('input[type=range]');
        const zoomValue = root.querySelector('.cropper-zoom-value');
        const sizeOut = root.querySelector('.cropper-size');
        const renditions = [...root.querySelectorAll('canvas[data-rendition]')];
        const out = document.createElement('canvas');

        // The frame the renditions are stored at, with room around it to show what an
        // out-zoomed logo will actually sit on.
        const margin = 40;

        let image = null;
        let baseScale = 1;      // the scale at which the image exactly fills the frame
        let zoom = 100;         // percent of that scale, 10 to 400
        let offsetX = 0;
        let offsetY = 0;
        let target = null;
        let bypass = false;
        let dragging = null;
        let pointers = new Map();
        let pinch = null;

        // The mode the panel is in, carried onto the element the draft tokens are scoped
        // to: the scoped block's dark selector is `#logo-cropper[data-theme='dark']`, so
        // without this the cropper renders the light palette on a dark page. Watched, not
        // read once, because the mode can be switched while this page is open.
        const syncMode = () => {
            root.dataset.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light';
        };

        syncMode();

        new MutationObserver(syncMode).observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['class'],
        });

        // Every colour in the stage and the previews is a draft token, read from this
        // element: a colour the admin changed but has not saved is the colour shown.
        const token = (name, fallback) => {
            const value = getComputedStyle(root).getPropertyValue(name).trim();

            return value === '' ? fallback : value;
        };

        const frame = () => {
            const width = canvas.width - margin * 2;
            const height = Math.round(width / ratio);

            return { x: margin, y: Math.round((canvas.height - height) / 2), width, height };
        };

        const scale = () => baseScale * (zoom / 100);

        const setZoom = (value, atX, atY) => {
            if (!image) {
                return;
            }

            const box = frame();
            const ax = atX ?? box.x + box.width / 2;
            const ay = atY ?? box.y + box.height / 2;
            // The point under the cursor stays under the cursor: zooming that jumps is a
            // cropper an admin fights instead of uses.
            const fixedX = (ax - offsetX) / scale();
            const fixedY = (ay - offsetY) / scale();

            zoom = Math.min(400, Math.max(10, value));
            zoomInput.value = String(Math.round(zoom));
            zoomValue.textContent = Math.round(zoom) + '%';
            offsetX = ax - fixedX * scale();
            offsetY = ay - fixedY * scale();

            render();
        };

        // "Fit": 100% is the scale at which the image covers the frame, which is where a
        // logo starts and where "passend maken" returns it to.
        const fit = () => {
            if (!image) {
                return;
            }

            const box = frame();
            baseScale = Math.max(box.width / image.width, box.height / image.height);
            zoom = 100;
            zoomInput.value = '100';
            zoomValue.textContent = '100%';
            offsetX = box.x + (box.width - image.width * scale()) / 2;
            offsetY = box.y + (box.height - image.height * scale()) / 2;
            render();
        };

        const readout = () => {
            const box = frame();
            const imageWidth = image.width * scale();
            const imageHeight = image.height * scale();
            const width = Math.max(0, Math.round((Math.min(box.x + box.width, offsetX + imageWidth) - Math.max(box.x, offsetX)) / scale()));
            const height = Math.max(0, Math.round((Math.min(box.y + box.height, offsetY + imageHeight) - Math.max(box.y, offsetY)) / scale()));

            sizeOut.textContent = `${root.dataset.size}: ${width} × ${height} px (${ratio}:1)`;
        };

        const render = () => {
            if (!image) {
                return;
            }

            const box = frame();
            // The stage is the dialog's own surface and the crop area is the page colour:
            // what is inside the frame is the logo on the site it will sit on, what is
            // outside it is not the crop at all. Two tokens, no scrim - a slab of text
            // colour at 55% was a light rectangle on a dark page and a dark one on a
            // light page, and it covered most of the dialog.
            const stageColour = token('--vakproef-surface', 'transparent');
            const paper = token('--vakproef-bg', 'transparent');
            const ink = token('--vakproef-text', 'transparent');

            context.clearRect(0, 0, canvas.width, canvas.height);
            context.fillStyle = stageColour;
            context.fillRect(0, 0, canvas.width, canvas.height);

            // The frame, and what the crop keeps: out-zoomed, the space around a smaller
            // logo is the site background, which is exactly what gets saved.
            context.save();
            context.beginPath();
            context.rect(box.x, box.y, box.width, box.height);
            context.clip();
            context.fillStyle = paper;
            context.fillRect(box.x, box.y, box.width, box.height);
            context.drawImage(image, offsetX, offsetY, image.width * scale(), image.height * scale());
            context.restore();

            // Rule of thirds, drawn twice so it reads on a white logo and on a black one.
            context.save();
            for (let step = 1; step <= 2; step += 1) {
                const x = box.x + (box.width * step) / 3;
                const y = box.y + (box.height * step) / 3;

                context.globalAlpha = 0.35;
                context.strokeStyle = ink;
                context.lineWidth = 3;
                context.beginPath();
                context.moveTo(x, box.y);
                context.lineTo(x, box.y + box.height);
                context.moveTo(box.x, y);
                context.lineTo(box.x + box.width, y);
                context.stroke();

                context.globalAlpha = 0.85;
                context.strokeStyle = paper;
                context.lineWidth = 1;
                context.stroke();
            }
            context.restore();

            // The frame itself: the text colour inside the page colour, in both modes, so
            // it is never a grey line on a grey stage.
            context.save();
            context.strokeStyle = ink;
            context.lineWidth = 3;
            context.strokeRect(box.x + 1.5, box.y + 1.5, box.width - 3, box.height - 3);
            context.strokeStyle = paper;
            context.lineWidth = 1;
            context.strokeRect(box.x + 3.5, box.y + 3.5, box.width - 7, box.height - 7);
            context.restore();

            readout();
            preview();
        };

        /**
         * The frame in image pixels, which is the one conversion this view has to get
         * right: the canvas draws the image at `scale()` times its own size, starting at
         * offsetX/offsetY, so a canvas pixel is 1/scale() of an image pixel.
         *
         * Handing the frame straight to `drawImage` as a source rectangle - canvas pixels
         * where image pixels are expected - is what made the preview show one crop and the
         * saved file another. Every crop goes through here, so there is one answer.
         */
        const sourceRect = () => {
            const box = frame();

            return {
                x: (box.x - offsetX) / scale(),
                y: (box.y - offsetY) / scale(),
                width: box.width / scale(),
                height: box.height / scale(),
            };
        };

        /**
         * The crop, drawn at the size and place a rendition will use. A source rectangle
         * that reaches past the image is clipped by the canvas, which is the out-zoom
         * case: the background filled here shows around the logo.
         */
        const drawCrop = (ctx, x, y, width, height, background) => {
            if (background !== null) {
                ctx.fillStyle = background;
                ctx.fillRect(x, y, width, height);
            }

            if (!image) {
                return;
            }

            const source = sourceRect();

            ctx.drawImage(
                image,
                source.x,
                source.y,
                source.width,
                source.height,
                x,
                y,
                width,
                height,
            );
        };

        const preview = () => {
            const surface = token('--vakproef-surface', 'transparent');
            const border = token('--vakproef-border', 'transparent');
            // The panel's bar is the page background, not the card surface: the preview
            // shows where the bar sits without a literal of its own.
            const page = token('--vakproef-bg', 'transparent');
            const logoHeight = Number.parseFloat(token('--vakproef-logo-height', '48')) || 48;

            renditions.forEach((element) => {
                const kind = element.dataset.rendition;
                const width = element.width;
                const height = element.height;
                const ctx = element.getContext('2d');

                ctx.clearRect(0, 0, width, height);

                ctx.fillStyle = kind === 'panel' ? page : surface;
                ctx.fillRect(0, 0, width, height);

                if (kind !== 'panel') {
                    ctx.fillStyle = border;
                    ctx.fillRect(0, height - 2, width, 2);
                }

                const logoPixelHeight = Math.min(logoHeight * 1.4, height - 24);
                const logoPixelWidth = logoPixelHeight * ratio;

                drawCrop(
                    ctx,
                    16,
                    Math.round((height - logoPixelHeight) / 2),
                    logoPixelWidth,
                    logoPixelHeight,
                    null,
                );
            });
        };

        const cropped = () => {
            // The largest rendition is 180px high; four times that is plenty for a retina
            // bar and keeps the upload small.
            out.width = 720;
            out.height = Math.round(720 / ratio);
            drawCrop(out.getContext('2d'), 0, 0, out.width, out.height, token('--vakproef-bg', 'transparent'));

            return out;
        };

        const pointInCanvas = (event) => {
            const rectangle = canvas.getBoundingClientRect();

            return {
                x: (event.clientX - rectangle.left) * (canvas.width / rectangle.width),
                y: (event.clientY - rectangle.top) * (canvas.height / rectangle.height),
            };
        };

        const open = (file) => {
            const reader = new FileReader();

            // Shown before the image decodes: a dialog that appears only once a decode
            // finished is a dialog the admin waits for after picking a file.
            syncMode();
            root.hidden = false;
            delete root.dataset.cropperOutput;
            canvas.focus();

            reader.onload = () => {
                const loaded = new Image();

                loaded.onload = () => {
                    image = loaded;
                    fit();
                };

                // A file the browser cannot decode (a renamed PDF, a broken download) goes
                // back to the field untouched rather than leaving an empty frame.
                loaded.onerror = close;

                loaded.src = String(reader.result);
            };

            reader.onerror = close;

            reader.readAsDataURL(file);
        };

        const close = () => {
            root.hidden = true;
            image = null;
            pointers = new Map();
            dragging = null;
            pinch = null;

            if (target) {
                target.value = '';
            }
        };

        const upload = (file) => {
            const input = target;

            if (!input) {
                return;
            }

            const transfer = new DataTransfer();
            transfer.items.add(file);
            bypass = true;
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
            bypass = false;
        };

        // Capture phase, so FilePond's own handler never sees the uncropped file.
        document.addEventListener('change', (event) => {
            const input = event.target;

            if (!root.isConnected || bypass || !(input instanceof HTMLInputElement) || input.type !== 'file' || !input.closest('.fi-fo-file-upload')) {
                return;
            }

            // The favicon field is a square and has its own control: catching its file
            // here is what gave an admin the logo's 4:1 frame for a 1:1 image. The field
            // is recognised by its own label association, never by position.
            if ((input.getAttribute('aria-labelledby') ?? '').endsWith('icon-label')) {
                return;
            }

            const file = input.files && input.files[0];

            if (!file) {
                return;
            }

            event.stopImmediatePropagation();
            event.stopPropagation();
            target = input;
            open(file);
        }, true);

        root.querySelector('.cropper-cancel').addEventListener('click', close);
        root.querySelector('.cropper-use').addEventListener('click', () => {
            const dataUrl = cropped().toDataURL('image/png');

            // The upload library owns the input node and may replace it, so the crop that
            // was handed over is published here, on the element this script owns: a
            // reader that samples the field instead is reading a node nobody promised.
            // The file below is built from these very bytes, so the two cannot drift.
            root.dataset.cropperOutput = dataUrl;

            const bytes = Uint8Array.from(atob(dataUrl.split(',')[1]), (character) => character.charCodeAt(0));

            upload(new File([bytes], 'logo.png', { type: 'image/png' }));
            root.hidden = true;
        });

        root.querySelector('.cropper-fit').addEventListener('click', fit);
        zoomInput.addEventListener('input', () => setZoom(Number(zoomInput.value)));

        // The wheel zooms instead of scrolling the dialog: a cropper that scrolls away
        // under the pointer is the one thing a zooming admin will not forgive.
        stage.addEventListener('wheel', (event) => {
            if (!image) {
                return;
            }

            event.preventDefault();
            const point = pointInCanvas(event);

            setZoom(zoom * (event.deltaY < 0 ? 1.12 : 1 / 1.12), point.x, point.y);
        }, { passive: false });

        stage.addEventListener('pointerdown', (event) => {
            if (!image) {
                return;
            }

            pointers.set(event.pointerId, pointInCanvas(event));
            stage.setPointerCapture(event.pointerId);

            if (pointers.size === 2) {
                const [first, second] = [...pointers.values()];
                pinch = {
                    distance: Math.hypot(first.x - second.x, first.y - second.y),
                    zoom,
                };
                dragging = null;

                return;
            }

            dragging = { x: event.clientX, y: event.clientY, offsetX, offsetY };
        });

        stage.addEventListener('pointermove', (event) => {
            if (!image || !pointers.has(event.pointerId)) {
                return;
            }

            pointers.set(event.pointerId, pointInCanvas(event));

            if (pointers.size === 2 && pinch !== null) {
                const [first, second] = [...pointers.values()];
                const distance = Math.hypot(first.x - second.x, first.y - second.y);

                if (pinch.distance > 0) {
                    setZoom((pinch.zoom * distance) / pinch.distance, (first.x + second.x) / 2, (first.y + second.y) / 2);
                }

                return;
            }

            if (!dragging) {
                return;
            }

            const factor = canvas.width / stage.getBoundingClientRect().width;
            offsetX = dragging.offsetX + (event.clientX - dragging.x) * factor;
            offsetY = dragging.offsetY + (event.clientY - dragging.y) * factor;
            render();
        });

        const release = (event) => {
            pointers.delete(event.pointerId);
            dragging = null;

            if (pointers.size < 2) {
                pinch = null;
            }
        };

        stage.addEventListener('pointerup', release);
        stage.addEventListener('pointercancel', release);

        // Arrow keys nudge by one pixel, with shift for ten: a wordmark that has to sit
        // exactly on the grid is a job for the keyboard, not for a steady hand.
        root.addEventListener('keydown', (event) => {
            if (root.hidden || event.target === zoomInput || !image) {
                return;
            }

            const step = event.shiftKey ? 10 : 1;
            const moves = {
                ArrowLeft: [-step, 0],
                ArrowRight: [step, 0],
                ArrowUp: [0, -step],
                ArrowDown: [0, step],
            };
            const move = moves[event.key];

            if (!move) {
                return;
            }

            event.preventDefault();
            offsetX += move[0];
            offsetY += move[1];
            render();
        });

        // "Crop the current logo": the stored logo comes through the same route the pages
        // use, same origin, so the canvas is not tainted and nothing has to be re-uploaded
        // to be re-shaped.
        document.addEventListener('click', async (event) => {
            const button = event.target instanceof Element ? event.target.closest('[data-logo-cropper-current]') : null;

            if (!button || !root.isConnected) {
                return;
            }

            event.preventDefault();

            const response = await fetch(button.getAttribute('data-logo-cropper-current'));
            const blob = await response.blob();

            // The FilePond input is the upload path; without it (a page with no upload
            // field) the cropper has nowhere to put the result.
            // The FilePond input is the upload path; without it (a page with no upload
            // field) the cropper has nowhere to put the result. Named by its own label: the
            // favicon upload sits on this page too, and "the first file input" would put a
            // 4:1 crop into the square field the day the form is reordered.
            const input = document.querySelector('.fi-fo-file-upload input[aria-labelledby$="logo-label"]');
            target = input instanceof HTMLInputElement ? input : null;
            open(new File([blob], 'logo.png', { type: 'image/png' }));
        });

        document.addEventListener('keydown', (event) => {
            if (root.isConnected && event.key === 'Escape' && !root.hidden) {
                close();
            }
        });

        // Readiness, said out loud: the labels above are filled in the same pass, but a
        // reader that infers "the listener is attached" from one of them is guessing.
        root.dataset.cropperReady = '1';
        };

        boot();
        document.addEventListener('DOMContentLoaded', boot);
        document.addEventListener('livewire:navigated', boot);
    })();
</script>
