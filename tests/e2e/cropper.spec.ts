/**
 * The logo cropper, proved in pixels, from the canvas to the logo the site serves.
 *
 * The defect this test exists for cannot be seen by reading the preview: the preview and
 * the saved file were cropped in different coordinate spaces, so an admin saw one crop
 * and the site served another. The only honest proof is a crop the eye can predict.
 *
 * So the test draws an 800x800 image with four coloured quadrants, hands it to the file
 * field, drags the top-left quadrant under the frame, zooms in until the frame sits well
 * inside it, and then reads back: every rendition canvas, the crop the cropper hands to
 * the field, and - after saving - the logo the site actually serves. All three must show
 * that quadrant's colour. The last one is the end of the chain: a wrong blob on its way
 * to the field is a wrong logo on the site, and only the served bytes can say otherwise.
 *
 * Geometry, for the reader: the stage canvas is 960x600 with a 40px margin, so the frame
 * is 880x220 (4:1). Fitting an 800x800 image gives scale 1.1 and the image overflows the
 * frame vertically, which is why the test drags before it zooms: the frame centre is what
 * zooming keeps still.
 *
 * Nothing here waits for the page to happen to be finished. The cropper publishes
 * `data-cropper-ready` when its listener is attached and `data-cropper-output` when it
 * hands a crop to the field, every read of a redrawn surface is polled until it settles,
 * and the drag is a sequence of pointer moves the stage handles one by one. A rerun that
 * "fixed" this test used to hide a race; there is no retry to hide behind now.
 */

import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';

import { signInAsAdmin } from './support/second-factor';

const RED: Rgb = { r: 255, g: 0, b: 0 };

type Rgb = { r: number; g: number; b: number };

/**
 * The logo field, found by its own label rather than by position: the appearance form has
 * a favicon upload next to it, and "the first file input" would quietly start uploading
 * the wrong file the day the form is reordered.
 */
function logoField(page: Page): Locator {
  return page
    .locator('.fi-fo-file-upload')
    .filter({ has: page.locator('input[aria-labelledby="form.logo-label"]') });
}

/** A file the browser made, with four quadrants, so a wrong crop shows the wrong colour. */
async function quadrants(page: Page): Promise<void> {
  await page.evaluate(() => {
    const canvas = document.createElement('canvas');
    canvas.width = 800;
    canvas.height = 800;
    const context = canvas.getContext('2d');

    if (context === null) {
      throw new Error('No 2d context.');
    }

    context.fillStyle = '#ff0000';
    context.fillRect(0, 0, 400, 400);
    context.fillStyle = '#00ff00';
    context.fillRect(400, 0, 400, 400);
    context.fillStyle = '#0000ff';
    context.fillRect(0, 400, 400, 400);
    context.fillStyle = '#ffff00';
    context.fillRect(400, 400, 400, 400);

    // FilePond turns the plain input it was given into its own browser input, and the
    // cropper catches that one: the file has to be handed to the field's real input.
    const input = document.querySelector<HTMLInputElement>(
      'input[aria-labelledby="form.logo-label"]',
    );

    if (input === null) {
      throw new Error('No logo file field on this page.');
    }

    return new Promise<void>((resolve) => {
      canvas.toBlob((blob) => {
        if (blob === null) {
          throw new Error('The canvas produced no png.');
        }

        const transfer = new DataTransfer();
        transfer.items.add(new File([blob], 'quadrants.png', { type: 'image/png' }));
        input.files = transfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
        resolve();
      }, 'image/png');
    });
  });
}

/** The colour in the middle of a canvas, which is where the logo is drawn. */
async function centreOf(canvas: Locator): Promise<Rgb> {
  return canvas.evaluate((element) => {
    const source = element as HTMLCanvasElement;
    const context = source.getContext('2d');

    if (context === null) {
      throw new Error('No 2d context on the rendition.');
    }

    const data = context.getImageData(
      Math.round(source.width / 2),
      Math.round(source.height / 2),
      1,
      1,
    ).data;

    return { r: data[0], g: data[1], b: data[2] };
  });
}

function closeTo(actual: Rgb, expected: Rgb, slack = 12): void {
  // A scale of 3.3 samples between pixels, so a channel can land a little either side.
  expect(Math.abs(actual.r - expected.r)).toBeLessThanOrEqual(slack);
  expect(Math.abs(actual.g - expected.g)).toBeLessThanOrEqual(slack);
  expect(Math.abs(actual.b - expected.b)).toBeLessThanOrEqual(slack);
}

function near(actual: Rgb, expected: Rgb): boolean {
  return (
    Math.abs(actual.r - expected.r) <= 12 &&
    Math.abs(actual.g - expected.g) <= 12 &&
    Math.abs(actual.b - expected.b) <= 12
  );
}

/**
 * Decodes a png the page can fetch, and reports the colour in its middle and its shape.
 *
 * No cache: the brand route answers `max-age=300` and the file name is reused between
 * uploads, so a cached body could answer for the previous file.
 */
async function samplePng(page: Page, source: string): Promise<Rgb & { ratio: number }> {
  return page.evaluate(async (url) => {
    const response = await fetch(url, { cache: 'no-store' });

    if (!response.ok) {
      throw new Error(`The image answered ${response.status}.`);
    }

    const bitmap = await createImageBitmap(await response.blob());
    const canvas = document.createElement('canvas');
    canvas.width = bitmap.width;
    canvas.height = bitmap.height;
    const context = canvas.getContext('2d');

    if (context === null) {
      throw new Error('No 2d context for the saved file.');
    }

    context.drawImage(bitmap, 0, 0);
    const data = context.getImageData(
      Math.round(bitmap.width / 2),
      Math.round(bitmap.height / 2),
      1,
      1,
    ).data;

    return { r: data[0], g: data[1], b: data[2], ratio: bitmap.width / bitmap.height };
  }, source);
}

/**
 * Clicks Save and waits for the save to have landed.
 *
 * A click returns when the browser has dispatched it, not when the server has answered, and
 * the save writes the renditions before it updates the row: navigating away straight after
 * the click reads the appearance from before it. Waiting for the request that carries the
 * `save` call, and for its answer, is waiting for the save itself.
 */
async function save(page: Page): Promise<void> {
  const saving = page.waitForRequest(
    (request) =>
      request.url().includes('/livewire/update') &&
      request.method() === 'POST' &&
      (request.postData() ?? '').includes('"save"'),
  );

  await page.getByRole('button', { name: /Opslaan|Save/ }).first().click();

  const response = await (await saving).response();

  if (response === null || !response.ok()) {
    throw new Error(`The save answered ${response?.status() ?? 'nothing'}.`);
  }
}

test('the cropper shows the same crop in the previews and in the file it saves', async ({
  page,
}) => {
  await signInAsAdmin(page);

  await page.goto('/admin/appearance');

  const cropper = page.locator('#logo-cropper');
  const field = logoField(page);

  // Readiness is published by the cropper, not inferred from a label: `data-cropper-ready`
  // is set once the document listener that catches the chosen file is attached, so the
  // file below cannot be handed over before anything is listening for it.
  await expect(cropper).toHaveAttribute('data-cropper-ready', '1');

  // The cropper boots before the upload field finishes mounting - FilePond turns the plain
  // input into its own browser input - and a file handed to a document without that input
  // is a race, not a crop. The class is the widget saying it has taken the field over.
  const logoInput = field.locator('input[aria-labelledby="form.logo-label"]');

  await expect(logoInput).toBeAttached();
  await expect(logoInput).toHaveClass(/filepond--browser/);

  await quadrants(page);

  await expect(cropper).toBeVisible();

  // The fit readout is the proof the file decoded and the first frame is on the stage: a
  // drag that starts before that moves an image that is not drawn yet.
  await expect(cropper.locator('.cropper-size')).toContainText('800 × 200');

  const canvas = cropper.locator('.cropper-canvas');
  const box = await canvas.boundingBox();

  if (box === null) {
    throw new Error('The stage has no box.');
  }

  // Canvas pixels to client pixels: the pointer moves in client space.
  const factor = box.width / 960;

  // At 100% the 800x800 image is drawn 880 wide and hangs 140px above the stage, so the
  // red quadrant's centre sits at canvas (260, 80) while the frame's centre is at
  // (480, 300). Drag that quadrant under the frame.
  const from = { x: box.x + 480 * factor, y: box.y + 300 * factor };
  const to = { x: box.x + (480 + 220) * factor, y: box.y + (300 + 220) * factor };

  await page.mouse.move(from.x, from.y);
  await page.mouse.down();

  // Twenty-two moves of ten canvas pixels each, awaited one at a time: every move is a
  // pointermove the stage handles before the next is sent, so none is coalesced away and
  // the last one is the position that lands.
  const moves = 22;

  for (let step = 1; step <= moves; step += 1) {
    await page.mouse.move(
      from.x + ((to.x - from.x) * step) / moves,
      from.y + ((to.y - from.y) * step) / moves,
    );
  }

  await page.mouse.up();

  // A drag that did not take would otherwise pass this test by luck: at 100% the readout
  // says how much of the image the frame covers, and 600x200 is the dragged position.
  await expect
    .poll(async () => (await cropper.locator('.cropper-size').textContent()) ?? '', {
      timeout: 10_000,
    })
    .toContain('600 × 200');

  // Zooming keeps the frame centre still, so red stays under it - and at 300% the frame
  // is 266 image pixels wide, well inside the 400-pixel quadrant.
  await cropper.locator('input[type=range]').evaluate((element) => {
    const input = element as HTMLInputElement;
    input.value = '300';
    input.dispatchEvent(new Event('input', { bubbles: true }));
  });

  await expect(cropper.locator('.cropper-zoom-value')).toHaveText('300%');

  // Each rendition is polled instead of sampled once: a canvas that is redrawn on the next
  // frame answers with the previous frame for a moment, and that is a stale read, not a
  // broken crop. Three and not four: the tab icon is a square of its own and left this
  // strip (it is the favicon's own control now), and the browser spec `favicon.spec.ts`
  // is what proves it stayed out.
  for (const kind of ['header', 'panel', 'mail']) {
    await expect
      .poll(
        async () => {
          const colour = await centreOf(cropper.locator(`canvas[data-rendition="${kind}"]`));

          return near(colour, RED) ? 'red' : `rgb(${colour.r}, ${colour.g}, ${colour.b})`;
        },
        { timeout: 10_000, message: `the ${kind} rendition shows the crop` },
      )
      .toBe('red');
  }

  await cropper.getByRole('button', { name: 'Gebruik deze uitsnede' }).click();

  // The crop the cropper published is the crop it handed over: read from the cropper's own
  // element, never from a file input the upload library owns and may replace. Read before
  // anything else waits: the field's upload re-renders the form, and a fresh cropper root
  // arrives without the mark its predecessor left.
  const published = await cropper.getAttribute('data-cropper-output');

  if (published === null) {
    throw new Error('The cropper did not publish the crop it handed to the field.');
  }

  // One item, processed: FilePond says `processing-complete` only once the field holds the
  // stored file, so the save below cannot race the upload it would have to persist.
  await expect(field.locator('.filepond--item')).toHaveAttribute(
    'data-filepond-item-state',
    'processing-complete',
  );

  const handed = await samplePng(page, published);

  // A field that still holds the file that was picked shows its 1:1 shape here.
  expect(Math.round(handed.ratio)).toBe(4);
  closeTo(handed, RED);

  // And the end of the chain: what the site serves after saving. Not the preview, not the
  // temporary upload, but the logo a visitor's browser downloads.
  await save(page);
  await page.goto('/');

  const served = page.locator('img.logo').first();

  await expect(served).toBeVisible();

  const source = await served.getAttribute('src');

  if (source === null) {
    throw new Error('The header logo has no source.');
  }

  const logo = await samplePng(page, new URL(source, page.url()).href);

  // The served logo is the wide rendition, so it is 4:1, and its middle is the red
  // quadrant - a 1:1 upload would have been centre-cropped to a colour of its own.
  expect(Math.round(logo.ratio)).toBe(4);
  closeTo(logo, RED, 4);
});
