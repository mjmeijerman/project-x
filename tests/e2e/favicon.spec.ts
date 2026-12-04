/**
 * The favicon, proved in pixels.
 *
 * The complaint that started this: "for the favicon it is handier to have a separate
 * upload, because it has a completely different shape". A favicon is a square seen at 32
 * pixels; the logo is a wordmark seen at 200. Reading the HTML cannot tell you whether the
 * tab now shows the admin's own square, or a logo squeezed into one - only the pixels of
 * the file the page links to can.
 *
 * So this test uploads two files and reads the served icon back through a canvas:
 *
 *   a 512x512 square    every pixel red, so the tab icon is red edge to edge
 *   a 400x100 band      a quarter-height red band on the brand colour, so "contained, not
 *                       stretched" is a number (about 8 rows of 32) and not an adjective
 *
 * The brand colour is read from the page's own custom property, not hard-coded: the test
 * asserts the icon sits on the colour the instance actually renders.
 */

import { expect, test } from '@playwright/test';

import { signInAsAdmin } from './support/second-factor';


const RED = { r: 255, g: 0, b: 0 };

type Rgb = { r: number; g: number; b: number };

/**
 * Draws an image in the browser, hands the bytes to the favicon field, and waits for
 * Livewire to have stored them.
 *
 * The bytes are set on the input FilePond listens to, which is how a person using the
 * field uploads it; a dispatcher loop would prove nothing about the field. The field is
 * found by its own label association rather than by position: there are two uploads on
 * this page now, and "the first file input" would quietly start uploading a logo the day
 * the form is reordered.
 */
async function upload(
  page: import('@playwright/test').Page,
  width: number,
  height: number,
): Promise<void> {
  const dataUrl = await page.evaluate(
    ({ width, height }) => {
      const canvas = document.createElement('canvas');
      canvas.width = width;
      canvas.height = height;
      const context = canvas.getContext('2d');

      if (context === null) {
        throw new Error('No 2d context.');
      }

      context.fillStyle = '#ff0000';
      context.fillRect(0, 0, width, height);

      return canvas.toDataURL('image/png');
    },
    { width, height },
  );

  const field = page
    .locator('.fi-fo-file-upload')
    .filter({ has: page.locator('input[aria-labelledby="form.icon-label"]') });

  // FilePond replaces the plain input it was given with its own browser input: finding
  // the field is not the same as the field being ready to take a file.
  await expect(field.locator('.filepond--root')).toHaveCount(1);

  await page.evaluate(
    async ({ dataUrl }) => {
      const blob = await (await fetch(dataUrl)).blob();
      const root = document
        .querySelector('input[aria-labelledby="form.icon-label"]')
        ?.closest('.filepond--root');

      if (!(root instanceof HTMLElement)) {
        throw new Error('No favicon upload field on this page.');
      }

      // The field's own API, the same one its drag-and-drop and browse buttons use, so
      // this uploads through the panel rather than around it.
      const pond = (window as unknown as { FilePond: { find: (element: Element) => { addFile: (file: File) => Promise<unknown> } } }).FilePond.find(root);

      await pond.addFile(new File([blob], 'favicon.png', { type: 'image/png' }));
    },
    { dataUrl },
  );

  // One item in the field, processed: FilePond says `processing-complete` only once the
  // upload has come back and the field holds the stored file. Waiting for the upload
  // response alone would let this test click Save before the panel knows about the file.
  await expect(field.locator('.filepond--item')).toHaveCount(1);
  await expect(field.locator('.filepond--item')).toHaveAttribute(
    'data-filepond-item-state',
    'processing-complete',
  );
}

/** Signs in and opens the appearance page, ready for a Save. */
async function open(page: import('@playwright/test').Page): Promise<void> {
  await signInAsAdmin(page);

  await page.goto('/admin/appearance');

  // The appearance page renders through Livewire, so the uploads appear after the
  // navigation commits. Waiting here, once, keeps every caller from having to.
  await expect(page.locator('input[aria-labelledby="form.icon-label"]')).toHaveCount(1);
}

/**
 * Clicks Save and waits for the save to have landed.
 *
 * A click returns when the browser has dispatched it, not when the server has answered, and
 * the save writes the renditions before it updates the row: navigating away straight after
 * the click can beat the save and read the appearance from before it. Waiting for the
 * request that actually carries the `save` call, and for its answer, is waiting for the save
 * itself rather than for a guess about how long it takes.
 */
async function save(page: import('@playwright/test').Page): Promise<void> {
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

/** The brand colour the instance renders, read from the page and not from a constant. */
async function brand(page: import('@playwright/test').Page): Promise<Rgb> {
  const hex = await page.evaluate(() =>
    getComputedStyle(document.documentElement).getPropertyValue('--vakproef-primary').trim(),
  );

  const match = /^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(hex);

  if (match === null) {
    throw new Error(`The page has no brand colour, it has "${hex}".`);
  }

  return { r: parseInt(match[1], 16), g: parseInt(match[2], 16), b: parseInt(match[3], 16) };
}

/**
 * Decodes the icon the page links to, and reports its size, its middle column of pixels
 * and two corners, so one round trip can answer "is it square", "what colour is it" and
 * "where does the image stop and the brand colour begin".
 */
async function iconPixels(page: import('@playwright/test').Page, href: string) {
  return page.evaluate(async (source) => {
    // No cache: the brand route answers `max-age=300`, and the second upload in this
    // test reuses the same file name. A cached body would make the assertion below pass
    // on the previous file, which is the one thing this test must not do.
    const response = await fetch(source, { cache: 'no-store' });

    if (!response.ok) {
      throw new Error(`The tab icon answered ${response.status}.`);
    }

    const bitmap = await createImageBitmap(await response.blob());
    const canvas = document.createElement('canvas');
    canvas.width = bitmap.width;
    canvas.height = bitmap.height;
    const context = canvas.getContext('2d');

    if (context === null) {
      throw new Error('No 2d context for the icon.');
    }

    context.drawImage(bitmap, 0, 0);

    const pixel = (x: number, y: number): [number, number, number] => {
      const data = context.getImageData(x, y, 1, 1).data;

      return [data[0], data[1], data[2]];
    };

    const middle = Math.floor(bitmap.width / 2);
    const column: [number, number, number][] = [];

    for (let y = 0; y < bitmap.height; y++) {
      column.push(pixel(middle, y));
    }

    return {
      width: bitmap.width,
      height: bitmap.height,
      corner: pixel(0, 0),
      column,
    };
  }, href);
}

function closeTo(actual: [number, number, number] | Rgb, expected: Rgb): void {
  const [r, g, b] = Array.isArray(actual) ? actual : [actual.r, actual.g, actual.b];

  // Lossless PNG, but a browser may round a channel while it resamples.
  expect(Math.abs(r - expected.r)).toBeLessThanOrEqual(4);
  expect(Math.abs(g - expected.g)).toBeLessThanOrEqual(4);
  expect(Math.abs(b - expected.b)).toBeLessThanOrEqual(4);
}

test('the tab shows the uploaded square favicon, and contains a wide one instead of stretching it', async ({
  page,
}) => {
  await open(page);

  // A 512x512 square: the shape the field asks for, and the shape the tab draws.
  await upload(page, 512, 512);
  await save(page);

  await page.goto('/');

  // The page links three sizes and a touch icon, and all of them are the uploaded file
  // rather than the logo's contained rendition: one icon, drawn from the admin's square.
  await expect(page.locator('link[rel="icon"][sizes="32x32"]')).toHaveAttribute(
    'href',
    /\/brand\/[a-z0-9_-]+\/favicon-32\.png$/,
  );
  await expect(page.locator('link[rel="icon"][sizes="96x96"]')).toHaveAttribute(
    'href',
    /favicon-96\.png$/,
  );
  await expect(page.locator('link[rel="apple-touch-icon"]')).toHaveAttribute(
    'href',
    /favicon-180\.png$/,
  );
  // Not the logo's square rendition, which is the fallback this replaces. The prefix is
  // spelled out: "icon-32.png" is a suffix of "favicon-32.png" and would match by luck.
  await expect(page.locator('link[rel="icon"][sizes="32x32"]')).not.toHaveAttribute(
    'href',
    /\/(?:logo|icon)-32\.png$/,
  );

  const square = await iconPixels(
    page,
    (await page.locator('link[rel="icon"][sizes="32x32"]').getAttribute('href')) ?? '',
  );

  expect(square.width).toBe(32);
  expect(square.height).toBe(32);
  closeTo(square.corner, RED);
  closeTo(square.column[16], RED);

  // The panel's own tab icon is the same file: one truth about the brand, not two.
  await page.goto('/admin/appearance');
  await expect(page.locator('link[rel="icon"]').first()).toHaveAttribute('href', /favicon-32\.png$/);

  // A 4:1 band, uploaded to the same field. It is contained on the brand colour, so the
  // tab icon is a small red stripe rather than a stretched red square.
  await upload(page, 400, 100);
  await save(page);

  await page.goto('/');

  const colour = await brand(page);
  const wide = await iconPixels(
    page,
    (await page.locator('link[rel="icon"][sizes="32x32"]').getAttribute('href')) ?? '',
  );

  expect(wide.width).toBe(32);
  expect(wide.height).toBe(32);

  // The corners are the field the image sits on, not white and not stretched pixels.
  closeTo(wide.corner, colour);

  const band = wide.column.filter((pixel) => Math.abs(pixel[0] - RED.r) <= 4 && pixel[1] <= 4);

  // 32 / 4:1 = 8 rows of red, within a pixel of rounding either way. A stretched image
  // would be 32 rows; a cropped one would lose the edges of the band and still be 32.
  expect(band.length).toBeGreaterThanOrEqual(6);
  expect(band.length).toBeLessThanOrEqual(10);

  // Centred: the band starts a quarter of the way down, not at the top.
  const first = wide.column.findIndex((pixel) => Math.abs(pixel[0] - RED.r) <= 4 && pixel[1] <= 4);
  expect(Math.abs(first - (32 - band.length) / 2)).toBeLessThanOrEqual(2);
});

/**
 * The favicon's own control, measured in the browser: one square frame and four previews
 * at exactly the pixels they name - and the logo cropper, once it is open, with no tab
 * icon in its strip and two bottom buttons that a keyboard can reach and a reader can
 * name.
 *
 * The defect behind it: a square uploaded to the favicon field opened a 4:1 cropper with
 * the logo's renditions, and the two buttons that end it were filled in by a script that
 * ran after the markup arrived.
 */
test('the favicon control is one square at four real sizes, and the logo cropper no longer previews it', async ({
  page,
}) => {
  await open(page);

  const control = page.locator('#favicon-control');
  await expect(control).toBeVisible();

  // Square by rule, measured on the rendered box: the frame stays 1:1 whatever file the
  // instance serves, so a wide upload can never turn it into a rectangle.
  const frame = await control.locator('[data-favicon-frame]').boundingBox();

  if (frame === null) {
    throw new Error('The favicon control has no frame.');
  }

  expect(Math.abs(frame.width - frame.height)).toBeLessThanOrEqual(1);
  expect(frame.width).toBeGreaterThanOrEqual(16);

  // The box, not the attribute: a dropped rule renders a 16px file at 32 and only the
  // rendered box knows it.
  for (const size of [16, 32, 96, 180]) {
    const box = await control.locator(`[data-favicon-preview="${size}"]`).boundingBox();

    expect(box?.width, `the ${size}px preview is ${size} CSS px wide`).toBe(size);
    expect(box?.height, `the ${size}px preview is ${size} CSS px high`).toBe(size);
  }

  // Now open the logo cropper: a file through the logo field's own browser input, the way
  // a person opens it.
  const field = page
    .locator('.fi-fo-file-upload')
    .filter({ has: page.locator('input[aria-labelledby="form.logo-label"]') });
  const logoInput = field.locator('input[aria-labelledby="form.logo-label"]');

  await expect(logoInput).toHaveClass(/filepond--browser/);

  await page.evaluate(() => {
    const canvas = document.createElement('canvas');
    canvas.width = 800;
    canvas.height = 200;
    const context = canvas.getContext('2d');

    if (context === null) {
      throw new Error('No 2d context.');
    }

    context.fillStyle = '#ff0000';
    context.fillRect(0, 0, 800, 200);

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
        transfer.items.add(new File([blob], 'wordmark.png', { type: 'image/png' }));
        input.files = transfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
        resolve();
      }, 'image/png');
    });
  });

  const cropper = page.locator('#logo-cropper');
  await expect(cropper).toBeVisible();

  // Three renditions, none of them a tab icon: a 4:1 crop is not a favicon, and the
  // favicon field is not this cropper's business any more.
  await expect(cropper.locator('canvas[data-rendition]')).toHaveCount(3);
  await expect(cropper.locator('canvas[data-rendition="favicon"]')).toHaveCount(0);
  await expect(cropper).not.toContainText('Tabbladsymbool');

  // The two bottom buttons are named in the markup and reachable with the keyboard: the
  // focus lands on the control, not on the dialog.
  for (const name of ['Annuleren', 'Gebruik deze uitsnede']) {
    const button = cropper.getByRole('button', { name });

    await expect(button).toHaveCount(1);

    await button.focus();

    await expect(button).toBeFocused();
  }
});
