{{--
    The logo cropper: browser-side cropping, with the renditions and both modes shown
    before anything is uploaded.

    Why it exists: a logo is the one brand token a visitor sees at four sizes at once -
    the bar (48px by default), the tab (32px), a phone icon (180px) - and until now the
    server centre-cropped whatever was uploaded, so a wide logo with the wordmark off to
    one side lost it without anyone choosing that.

    How it works, and why it is this small: the panel's upload field already runs
    FilePond, which processes whatever the browser's file input reports. This script
    listens in the capture phase on that input, keeps the chosen file from reaching
    FilePond, and re-dispatches it as the cropped PNG once the admin is happy. No second
    upload path, no new route, no server-side state: the panel's own upload handles the
    file, and the server still centre-crops as a no-op for an image that is already 4:1.

    No colour literal anywhere: the preview panes read the draft tokens from the panel's
    own custom properties, so what they show is what the stylesheet will render.
--}}
<div
    id="logo-cropper"
    data-crop-ratio="4"
    data-title="{{ __('panel.cropper.title') }}"
    data-help="{{ __('panel.cropper.help') }}"
    data-zoom="{{ __('panel.cropper.zoom') }}"
    data-use="{{ __('panel.cropper.use') }}"
    data-cancel="{{ __('panel.cropper.cancel') }}"
    hidden
>
    <div role="dialog" aria-modal="true" aria-label="{{ __('panel.cropper.title') }}" class="cropper-dialog">
        <p class="cropper-help"></p>
        <div class="cropper-stage"><canvas class="cropper-canvas" width="720" height="240"></canvas></div>
        <label class="cropper-zoom">
            <span></span>
            <input type="range" min="100" max="400" value="100" step="1">
        </label>
        <div class="cropper-previews">
            <div class="cropper-mock" data-theme="light">
                <img alt="" data-size="32"><img alt="" data-size="64"><img alt="" data-size="128">
            </div>
            <div class="cropper-mock" data-theme="dark">
                <img alt="" data-size="32"><img alt="" data-size="64"><img alt="" data-size="128">
            </div>
        </div>
        <div class="cropper-actions">
            <button type="button" class="cropper-cancel"></button>
            <button type="button" class="cropper-use"></button>
        </div>
    </div>
</div>

<style>
    #logo-cropper { position: fixed; inset: 0; z-index: 50; display: flex; align-items: center; justify-content: center; background: color-mix(in srgb, var(--gray-950) 60%, transparent); }
    #logo-cropper[hidden] { display: none; }
    #logo-cropper .cropper-dialog { background: var(--gray-50); color: var(--gray-950); border-radius: .75rem; padding: 1.25rem; width: min(48rem, 92vw); box-shadow: 0 1rem 3rem color-mix(in srgb, var(--gray-950) 35%, transparent); }
    #logo-cropper .cropper-help { margin: 0 0 .75rem; font-size: .85rem; }
    #logo-cropper .cropper-stage { background: var(--gray-200); border-radius: .5rem; overflow: hidden; cursor: grab; touch-action: none; }
    #logo-cropper .cropper-canvas { display: block; width: 100%; height: auto; }
    #logo-cropper .cropper-zoom { display: flex; gap: .5rem; align-items: center; margin: .75rem 0; font-size: .8rem; }
    #logo-cropper .cropper-zoom input { flex: 1; }
    #logo-cropper .cropper-previews { display: grid; grid-template-columns: 1fr 1fr; gap: .5rem; }
    #logo-cropper .cropper-mock { display: flex; gap: .75rem; align-items: center; padding: .75rem; border-radius: .5rem; border: 1px solid var(--gray-300); }
    /* The two panes read the panel's own gray scale: one light, one dark, both from the
       design system rather than from a hex value typed into this file. */
    #logo-cropper .cropper-mock[data-theme='light'] { background: var(--gray-100); }
    #logo-cropper .cropper-mock[data-theme='dark'] { background: var(--gray-900); }
    #logo-cropper .cropper-actions { display: flex; gap: .5rem; justify-content: flex-end; margin-top: 1rem; }
    #logo-cropper .cropper-actions button { border-radius: .375rem; padding: .5rem .9rem; font: inherit; font-size: .85rem; cursor: pointer; border: 1px solid var(--gray-400); background: transparent; }
    #logo-cropper .cropper-use { background: var(--primary-600); border-color: var(--primary-600); color: var(--gray-50); font-weight: 600; }
</style>

<script>
    (() => {
        const root = document.getElementById('logo-cropper');

        if (!root || root.dataset.bound === 'yes') {
            return;
        }

        root.dataset.bound = 'yes';

        const ratio = Number(root.dataset.cropRatio) || 4;
        const dialog = root.querySelector('.cropper-dialog');
        const canvas = root.querySelector('.cropper-canvas');
        const context = canvas.getContext('2d');
        const zoom = root.querySelector('input[type=range]');
        const stage = root.querySelector('.cropper-stage');
        const mocks = [...root.querySelectorAll('.cropper-mock img')];
        const out = document.createElement('canvas');

        let image = null;
        let scale = 1;
        let offsetX = 0;
        let offsetY = 0;
        let target = null;
        let dragging = null;
        let bypass = false;

        root.querySelector('.cropper-help').textContent = root.dataset.help;
        root.querySelector('.cropper-use').textContent = root.dataset.use;
        root.querySelector('.cropper-cancel').textContent = root.dataset.cancel;
        root.querySelector('.cropper-zoom span').textContent = root.dataset.zoom;

        const cropBox = () => {
            // The visible crop window: the canvas, at the ratio the renditions are
            // stored at, so what is inside it is exactly what will be kept.
            const height = Math.round(canvas.width / ratio);

            return { x: 0, y: Math.round((canvas.height - height) / 2), width: canvas.width, height };
        };

        const render = () => {
            if (!image) {
                return;
            }

            context.clearRect(0, 0, canvas.width, canvas.height);
            const width = image.width * scale;
            const height = image.height * scale;
            context.drawImage(image, offsetX, offsetY, width, height);

            // Everything outside the crop window is dimmed rather than hidden: an admin
            // pulling a wordmark into frame needs to see what they are cutting off.
            const box = cropBox();
            const dim = getComputedStyle(document.documentElement).getPropertyValue('--gray-50') || 'transparent';
            context.save();
            context.globalAlpha = 0.65;
            context.fillStyle = dim;
            context.fillRect(0, 0, canvas.width, box.y);
            context.fillRect(0, box.y + box.height, canvas.width, canvas.height - box.y - box.height);
            context.restore();
            context.strokeStyle = dim;
            context.lineWidth = 2;
            context.strokeRect(box.x + 1, box.y + 1, box.width - 2, box.height - 2);

            preview();
        };

        const croppedCanvas = () => {
            const box = cropBox();
            const sourceX = Math.max(0, (box.x - offsetX) / scale);
            const sourceY = Math.max(0, (box.y - offsetY) / scale);
            const sourceWidth = Math.min(image.width - sourceX, box.width / scale);
            const sourceHeight = Math.min(image.height - sourceY, box.height / scale);

            // The largest rendition is 180px high; four times that is plenty for a retina
            // bar and keeps the upload small.
            out.width = 720;
            out.height = Math.round(720 / ratio);
            const target = out.getContext('2d');
            target.clearRect(0, 0, out.width, out.height);
            target.drawImage(image, sourceX, sourceY, sourceWidth, sourceHeight, 0, 0, out.width, out.height);

            return out;
        };

        const preview = () => {
            const cropped = croppedCanvas();

            mocks.forEach((mock) => {
                const height = Number(mock.dataset.size);
                const small = document.createElement('canvas');
                small.width = Math.round(height * ratio);
                small.height = height;
                small.getContext('2d').drawImage(cropped, 0, 0, small.width, small.height);
                mock.src = small.toDataURL('image/png');
                mock.style.height = height + 'px';
            });
        };

        const open = (file) => {
            const reader = new FileReader();

            reader.onload = () => {
                const loaded = new Image();

                loaded.onload = () => {
                    image = loaded;
                    scale = Math.max(canvas.width / loaded.width, cropBox().height / loaded.height);
                    offsetX = (canvas.width - loaded.width * scale) / 2;
                    offsetY = cropBox().y + (cropBox().height - loaded.height * scale) / 2;
                    zoom.value = '100';
                    render();
                    root.hidden = false;
                    root.querySelector('.cropper-use').focus();
                };

                loaded.src = String(reader.result);
            };

            reader.readAsDataURL(file);
        };

        const close = () => {
            root.hidden = true;
            image = null;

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

            if (bypass || !(input instanceof HTMLInputElement) || input.type !== 'file' || !input.closest('.fi-fo-file-upload')) {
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
            croppedCanvas().toBlob((blob) => {
                if (blob) {
                    upload(new File([blob], 'logo.png', { type: 'image/png' }));
                }

                root.hidden = true;
            }, 'image/png');
        });

        zoom.addEventListener('input', () => {
            if (!image) {
                return;
            }

            const box = cropBox();
            const centreX = (box.x + box.width / 2 - offsetX) / scale;
            const centreY = (box.y + box.height / 2 - offsetY) / scale;
            const base = Math.max(canvas.width / image.width, box.height / image.height);
            scale = base * (Number(zoom.value) / 100);
            offsetX = box.x + box.width / 2 - centreX * scale;
            offsetY = box.y + box.height / 2 - centreY * scale;
            render();
        });

        stage.addEventListener('pointerdown', (event) => {
            dragging = { x: event.clientX, y: event.clientY, offsetX, offsetY };
            stage.setPointerCapture(event.pointerId);
        });

        stage.addEventListener('pointermove', (event) => {
            if (!dragging) {
                return;
            }

            const factor = canvas.width / stage.getBoundingClientRect().width;
            offsetX = dragging.offsetX + (event.clientX - dragging.x) * factor;
            offsetY = dragging.offsetY + (event.clientY - dragging.y) * factor;
            render();
        });

        stage.addEventListener('pointerup', () => { dragging = null; });
        stage.addEventListener('pointercancel', () => { dragging = null; });

        // "Crop the current logo": the stored logo comes through the same route the pages
        // use, same origin, so the canvas is not tainted and nothing has to be re-uploaded
        // to be re-shaped.
        document.addEventListener('click', async (event) => {
            const button = event.target instanceof Element ? event.target.closest('[data-logo-cropper-current]') : null;

            if (!button) {
                return;
            }

            event.preventDefault();

            const response = await fetch(button.getAttribute('data-logo-cropper-current'));
            const blob = await response.blob();

            // The FilePond input is the upload path; without it (a page with no upload
            // field) the cropper has nowhere to put the result.
            const input = document.querySelector('.fi-fo-file-upload input[type=file]');
            target = input instanceof HTMLInputElement ? input : null;
            open(new File([blob], 'logo.png', { type: 'image/png' }));
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !root.hidden) {
                close();
            }
        });
    })();
</script>
