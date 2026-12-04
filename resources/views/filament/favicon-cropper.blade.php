{{--
    The favicon cropper: a square, from its own field, before anything is uploaded.

    Why it exists: the favicon field uploaded whatever file the admin chose and the server
    contained a non-square one on the brand colour, so a mark with a wordmark bolted on the
    side arrived in the tab as a tiny band on green. #40 removed the favicon rendition from
    the logo's cropper (right: a 4:1 frame cannot choose a 1:1 square) and promised the
    favicon "its own square 1:1 crop - its own frame, its own copy, its own previews". This
    is that control, and it is the second half of the same promise.

    How it hooks in, in one sentence: the panel's upload field already runs FilePond, which
    processes whatever the browser's file input reports. This script listens in the capture
    phase on that input, keeps the chosen file from reaching FilePond, and re-dispatches it
    as the cropped square PNG once the admin is happy. No second upload path, no new route,
    no server-side state - the same mechanism as `logo-cropper.blade.php`, which skips this
    field by its own label association, so each field has exactly one owner.

    A vector is not intercepted: an SVG is drawn by the browser at every size, cropping it
    here would bake one size in, and `FaviconRenditions` accepts it as it is.

    The four previews are drawn at the size they are shown at - 16, 32, 96 and 180 CSS
    pixels - because "looks fine at 180" says nothing about the tab. They come from the
    same crop the file is saved from, so they are previews and not promises, and the panel
    repeats them from the saved file after Save (`current-icon.blade.php`).

    No colour literal anywhere: every surface, border and label comes from the draft tokens
    scoped to this element, and `data-theme` follows the panel's own mode, so the dialog is
    dark on a dark page and light on a light one.
--}}
@props(['tokens', 'mode' => 'light'])

<div
    id="favicon-cropper"
    data-crop-ratio="1"
    data-size="{{ __('panel.favicon_cropper.size') }}"
    hidden
>
    <x-theme-tokens :tokens="$tokens" :media="false" :scope="'#favicon-cropper'" />

    <div role="dialog" aria-modal="true" aria-label="{{ __('panel.favicon_cropper.title') }}" class="cropper-dialog">
        <p class="cropper-help">{{ __('panel.favicon_cropper.help') }}</p>

        <div class="cropper-layout">
            <div class="cropper-stage">
                <canvas class="cropper-canvas" width="720" height="720" tabindex="0" aria-label="{{ __('panel.favicon_cropper.size') }}"></canvas>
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
                <p class="cropper-out-zoom">{{ __('panel.favicon_cropper.out_zoom') }}</p>

                <h3>{{ __('panel.favicon_cropper.previews') }}</h3>

                <ul class="cropper-renditions">
                    <li>
                        <span>{{ __('panel.favicon_cropper.preview_tab') }}</span>
                        <canvas data-rendition="16" width="16" height="16"></canvas>
                    </li>
                    <li>
                        <span>{{ __('panel.favicon_cropper.preview_tab_2x') }}</span>
                        <canvas data-rendition="32" width="32" height="32"></canvas>
                    </li>
                    <li>
                        <span>{{ __('panel.favicon_cropper.preview_bookmark') }}</span>
                        <canvas data-rendition="96" width="96" height="96"></canvas>
                    </li>
                    <li>
                        <span>{{ __('panel.favicon_cropper.preview_phone') }}</span>
                        <canvas data-rendition="180" width="180" height="180"></canvas>
                    </li>
                </ul>
            </div>
        </div>

        <div class="cropper-actions">
            <button type="button" class="cropper-cancel">{{ __('panel.cropper.cancel') }}</button>
            <button type="button" class="cropper-use">{{ __('panel.favicon_cropper.use') }}</button>
        </div>
    </div>
</div>

<style>
    /* The same scaffolding as the logo cropper, and for the same reasons: a fixed layer
       over the page, a stage that is the site colour inside the frame, and a frame drawn
       twice so it reads on a white mark and on a black one. */
    #favicon-cropper { position: fixed; inset: 0; z-index: 50; display: flex; align-items: center; justify-content: center; padding: 1rem; overflow: auto; background: color-mix(in srgb, var(--vakproef-bg) 78%, transparent); }
    #favicon-cropper[hidden] { display: none; }
    #favicon-cropper .cropper-dialog { background: var(--vakproef-surface); color: var(--vakproef-text); border: 1px solid var(--vakproef-border); border-radius: var(--vakproef-radius); padding: 1.25rem; width: min(56rem, 96vw); max-height: 94vh; overflow: auto; box-shadow: 0 1rem 3rem color-mix(in srgb, var(--vakproef-text) 28%, transparent); }
    #favicon-cropper .cropper-help { margin: 0 0 .75rem; font-size: .9rem; }
    #favicon-cropper .cropper-layout { display: grid; grid-template-columns: minmax(0, 1fr) minmax(13rem, 1fr); gap: 1rem; align-items: start; }
    #favicon-cropper .cropper-stage { position: relative; }
    #favicon-cropper .cropper-canvas { display: block; width: 100%; height: auto; border-radius: var(--vakproef-radius-sm); touch-action: none; cursor: grab; background: var(--vakproef-surface); }
    #favicon-cropper .cropper-canvas:active { cursor: grabbing; }
    #favicon-cropper .cropper-canvas:focus-visible, #favicon-cropper button:focus-visible, #favicon-cropper .cropper-zoom input:focus-visible { outline: 2px solid var(--vakproef-primary); outline-offset: 2px; }
    #favicon-cropper .cropper-size { position: absolute; top: .6rem; left: .75rem; margin: 0; padding: .2rem .6rem; border-radius: var(--vakproef-radius-sm); background: color-mix(in srgb, var(--vakproef-surface) 88%, transparent); color: var(--vakproef-text); font-size: .8rem; font-variant-numeric: tabular-nums; }
    #favicon-cropper .cropper-side { display: grid; gap: .5rem; font-size: .85rem; }
    #favicon-cropper .cropper-zoom { display: flex; gap: .5rem; align-items: center; }
    #favicon-cropper .cropper-zoom input { flex: 1; min-width: 0; }
    #favicon-cropper .cropper-zoom-value { min-width: 3.5rem; text-align: right; font-variant-numeric: tabular-nums; }
    #favicon-cropper .cropper-fit { justify-self: start; border-radius: var(--vakproef-radius-sm); padding: .35rem .7rem; font: inherit; font-size: .85rem; cursor: pointer; border: 1px solid var(--vakproef-border); background: transparent; color: inherit; }
    #favicon-cropper .cropper-hint, #favicon-cropper .cropper-out-zoom { margin: 0; color: var(--vakproef-muted); }
    #favicon-cropper h3 { margin: .5rem 0 0; font-size: .8rem; letter-spacing: .05em; text-transform: uppercase; color: var(--vakproef-muted); }
    #favicon-cropper .cropper-renditions { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 1rem; align-items: flex-end; }
    #favicon-cropper .cropper-renditions li { display: grid; gap: .2rem; justify-items: center; }
    #favicon-cropper .cropper-renditions span { font-size: .7rem; letter-spacing: .04em; text-transform: uppercase; color: var(--vakproef-muted); }
    /* Drawn at its own pixel size, like the panel's own preview block: a 16 is a 16. */
    #favicon-cropper .cropper-renditions canvas { display: block; border: 1px solid var(--vakproef-border); outline: 1px solid var(--vakproef-border); outline-offset: -2px; }
    #favicon-cropper .cropper-actions { display: flex; flex-wrap: wrap; gap: .5rem; justify-content: flex-end; margin-top: 1rem; }
    #favicon-cropper .cropper-actions button { border-radius: var(--vakproef-radius-sm); padding: .5rem .9rem; font: inherit; font-size: .85rem; cursor: pointer; border: 1px solid var(--vakproef-border); background: transparent; color: inherit; }
    #favicon-cropper .cropper-actions .cropper-use { background: var(--vakproef-primary); border-color: var(--vakproef-primary); color: var(--vakproef-on-primary); font-weight: 600; }
    @media (max-width: 50rem) {
        #favicon-cropper .cropper-layout { grid-template-columns: 1fr; }
    }
</style>

<script>
    (() => {
        const boot = () => {
            const root = document.getElementById('favicon-cropper');

            if (!root || root.dataset.bound === 'yes') {
                return;
            }

            root.dataset.bound = 'yes';

        const ratio = 1;
        const canvas = root.querySelector('.cropper-canvas');
        const context = canvas.getContext('2d');
        const stage = root.querySelector('.cropper-stage');
        const zoomInput = root.querySelector('input[type=range]');
        const zoomValue = root.querySelector('.cropper-zoom-value');
        const sizeOut = root.querySelector('.cropper-size');
        const renditions = [...root.querySelectorAll('canvas[data-rendition]')];
        const out = document.createElement('canvas');

        // The frame, with room around it to show what an out-zoomed mark sits on.
        const margin = 40;

        let image = null;
        let baseScale = 1;
        let zoom = 100;
        let offsetX = 0;
        let offsetY = 0;
        let target = null;
        let bypass = false;
        let dragging = null;
        let pointers = new Map();
        let pinch = null;

        const syncMode = () => {
            root.dataset.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light';
        };

        syncMode();

        new MutationObserver(syncMode).observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['class'],
        });

        const token = (name, fallback) => {
            const value = getComputedStyle(root).getPropertyValue(name).trim();

            return value === '' ? fallback : value;
        };

        // Square by construction: the width is the shorter side of the canvas, so the
        // frame is 1:1 whatever the canvas is drawn at inside its box.
        const frame = () => {
            const side = Math.min(canvas.width, canvas.height) - margin * 2;

            return {
                x: Math.round((canvas.width - side) / 2),
                y: Math.round((canvas.height - side) / 2),
                width: side,
                height: side,
            };
        };

        const scale = () => baseScale * (zoom / 100);

        const setZoom = (value, atX, atY) => {
            if (!image) {
                return;
            }

            const box = frame();
            const ax = atX ?? box.x + box.width / 2;
            const ay = atY ?? box.y + box.height / 2;
            const fixedX = (ax - offsetX) / scale();
            const fixedY = (ay - offsetY) / scale();

            zoom = Math.min(400, Math.max(10, value));
            zoomInput.value = String(Math.round(zoom));
            zoomValue.textContent = Math.round(zoom) + '%';
            offsetX = ax - fixedX * scale();
            offsetY = ay - fixedY * scale();

            render();
        };

        // 100% is the scale at which the image covers the frame, and the square starts
        // filled: a tab icon with a margin baked in is a smaller icon than the file says.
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

            sizeOut.textContent = `${root.dataset.size}: ${width} × ${height} px (1:1)`;
        };

        const sourceRect = () => {
            const box = frame();

            return {
                x: (box.x - offsetX) / scale(),
                y: (box.y - offsetY) / scale(),
                width: box.width / scale(),
                height: box.height / scale(),
            };
        };

        const drawCrop = (ctx, x, y, width, height, background) => {
            if (background !== null) {
                ctx.fillStyle = background;
                ctx.fillRect(x, y, width, height);
            }

            if (!image) {
                return;
            }

            const source = sourceRect();

            ctx.drawImage(image, source.x, source.y, source.width, source.height, x, y, width, height);
        };

        const render = () => {
            if (!image) {
                return;
            }

            const box = frame();
            const stageColour = token('--vakproef-surface', 'transparent');
            const paper = token('--vakproef-bg', 'transparent');
            const ink = token('--vakproef-text', 'transparent');

            context.clearRect(0, 0, canvas.width, canvas.height);
            context.fillStyle = stageColour;
            context.fillRect(0, 0, canvas.width, canvas.height);

            context.save();
            context.beginPath();
            context.rect(box.x, box.y, box.width, box.height);
            context.clip();
            context.fillStyle = paper;
            context.fillRect(box.x, box.y, box.width, box.height);
            context.drawImage(image, offsetX, offsetY, image.width * scale(), image.height * scale());
            context.restore();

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

        const preview = () => {
            const paper = token('--vakproef-bg', 'transparent');

            renditions.forEach((element) => {
                const side = element.width;
                const ctx = element.getContext('2d');

                ctx.clearRect(0, 0, side, side);
                drawCrop(ctx, 0, 0, side, side, paper);
            });
        };

        const cropped = () => {
            // 512 is four times the largest shipped rendition (180), so a phone's home
            // screen and a retina bookmark have real pixels to eat.
            out.width = 512;
            out.height = 512;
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

            syncMode();
            root.hidden = false;
            delete root.dataset.faviconOutput;
            canvas.focus();

            reader.onload = () => {
                const loaded = new Image();

                loaded.onload = () => {
                    image = loaded;
                    fit();
                };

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

            // The favicon field, recognised by its own label association and never by
            // position: this cropper owns the square and the logo cropper skips it by the
            // same test, so one field has one owner.
            if (!(input.getAttribute('aria-labelledby') ?? '').endsWith('icon-label')) {
                return;
            }

            const file = input.files && input.files[0];

            // A vector is drawn by the browser at every size; cropping it would bake one
            // size in, so it goes to the field as it is.
            if (!file || file.type === 'image/svg+xml') {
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

            // Published on the element this script owns: the upload library may replace
            // the input node, so a reader that samples the field is reading a node nobody
            // promised. The file below is built from these very bytes.
            root.dataset.faviconOutput = dataUrl;

            const bytes = Uint8Array.from(atob(dataUrl.split(',')[1]), (character) => character.charCodeAt(0));

            upload(new File([bytes], 'favicon.png', { type: 'image/png' }));
            root.hidden = true;
        });

        root.querySelector('.cropper-fit').addEventListener('click', fit);
        zoomInput.addEventListener('input', () => setZoom(Number(zoomInput.value)));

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

        // "Crop the current favicon": the stored icon comes through the route the pages
        // use, same origin, so the canvas is not tainted and nothing has to be re-uploaded
        // to be re-shaped.
        document.addEventListener('click', async (event) => {
            const button = event.target instanceof Element ? event.target.closest('[data-favicon-cropper-current]') : null;

            if (!button || !root.isConnected) {
                return;
            }

            event.preventDefault();

            const response = await fetch(button.getAttribute('data-favicon-cropper-current') ?? '');
            const blob = await response.blob();
            const input = document.querySelector('.fi-fo-file-upload input[aria-labelledby$="icon-label"]');
            target = input instanceof HTMLInputElement ? input : null;
            open(new File([blob], 'favicon.png', { type: 'image/png' }));
        });

        document.addEventListener('keydown', (event) => {
            if (root.isConnected && event.key === 'Escape' && !root.hidden) {
                close();
            }
        });

        root.dataset.cropperReady = '1';
        };

        boot();
        document.addEventListener('DOMContentLoaded', boot);
        document.addEventListener('livewire:navigated', boot);
    })();
</script>
