import { expect, test } from '@playwright/test';

import { signInAsAdmin } from './support/second-factor';

/**
 * The favicon's own square cropper, walked the way an admin walks it.
 *
 * The defect this covers: an upload for the favicon went straight to the field, so a mark
 * with a wordmark bolted on the side arrived in the tab as a band. #40 took the favicon
 * rendition out of the logo's 4:1 cropper - correct, a 4:1 frame cannot choose a square -
 * and promised the favicon "its own square 1:1 crop, its own frame, its own copy, its own
 * previews". This spec is that promise, from the file input to the saved renditions.
 *
 * Two things only a browser can answer are asked here: does a real file dropped into the
 * field open the square cropper (not the logo's), and does the file that reaches the
 * server come out square at the sizes the pages link.
 */

const FAVICON_INPUT = 'input[aria-labelledby="form.icon-label"]';

/** Signs in, opens the appearance page, and waits for the field to be file-ready. */
async function openPage(page: import('@playwright/test').Page): Promise<void> {
  await signInAsAdmin(page);
  await page.goto('/admin/appearance');

  await expect(page.locator(FAVICON_INPUT)).toHaveCount(1);
  await expect(
    page.locator('.fi-fo-file-upload').filter({ has: page.locator(FAVICON_INPUT) }).locator('.filepond--root'),
  ).toHaveCount(1);
}

/** A 640x360 PNG with a red band down one side and the rest green: not square, and the
 * two halves are far apart, so a centre crop and a stretched file cannot be confused. */
async function broadPng(page: import('@playwright/test').Page): Promise<Buffer> {
  const dataUrl = await page.evaluate(() => {
    const canvas = document.createElement('canvas');
    canvas.width = 640;
    canvas.height = 360;
    const context = canvas.getContext('2d');

    if (context === null) {
      throw new Error('No 2d context.');
    }

    context.fillStyle = '#00c000';
    context.fillRect(0, 0, 640, 360);
    context.fillStyle = '#ff0000';
    context.fillRect(0, 0, 160, 360);

    return canvas.toDataURL('image/png');
  });

  return Buffer.from(dataUrl.split(',')[1] ?? '', 'base64');
}

/** The crop the dialog is showing, as a data URL: the one thing to compare before and
 * after a drag. */
async function canvasSnapshot(page: import('@playwright/test').Page): Promise<string> {
  return page.evaluate(() => {
    const canvas = document.querySelector('#favicon-cropper .cropper-canvas');

    if (!(canvas instanceof HTMLCanvasElement)) {
      throw new Error('No favicon cropper canvas.');
    }

    return canvas.toDataURL('image/png');
  });
}

test('a favicon is dragged into its own square, saved square, and shown at four sizes', async ({ page }) => {
  await openPage(page);

  // The field's real file input, the one FilePond is given before it replaces the UI: a
  // set of files here is what a person's "browse" produces, change event and all.
  await page.locator(FAVICON_INPUT).setInputFiles({
    name: 'merk.png',
    mimeType: 'image/png',
    buffer: await broadPng(page),
  });

  // The square cropper opens - not the logo's 4:1 frame.
  const cropper = page.locator('#favicon-cropper');
  await expect(cropper).toBeVisible();
  await expect(cropper).toHaveAttribute('data-crop-ratio', '1');
  await expect(page.locator('#logo-cropper')).toBeHidden();

  // Its own copy and its own four previews, at the four sizes a person meets a favicon.
  await expect(cropper.locator('.cropper-help')).toHaveText('Sleep de favicon, zoom met het wiel of met twee vingers, en kies dan "Gebruik dit vierkant".');

  for (const size of [16, 32, 96, 180]) {
    await expect(cropper.locator(`canvas[data-rendition="${size}"]`)).toHaveCount(1);
  }

  // Drag: the crop under the frame moves, and the dialog shows it moving.
  const before = await canvasSnapshot(page);
  const box = await cropper.locator('.cropper-canvas').boundingBox();

  if (box === null) {
    throw new Error('The favicon cropper has no canvas box.');
  }

  await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
  await page.mouse.down();
  await page.mouse.move(box.x + box.width / 2 + 60, box.y + box.height / 2 + 20, { steps: 8 });
  await page.mouse.up();

  await expect.poll(async () => canvasSnapshot(page)).not.toBe(before);

  // "Use this square": the cropped PNG is handed to the field, and the dialog closes.
  await cropper.getByRole('button', { name: 'Gebruik dit vierkant' }).click();
  await expect(cropper).toBeHidden();

  // A square of the crop was published, and it is square: the file below is built from
  // these very bytes, so this is what the server will store.
  const output = await cropper.getAttribute('data-favicon-output');

  expect(output).toMatch(/^data:image\/png;base64,/);

  const saved = Buffer.from((output ?? '').split(',')[1] ?? '', 'base64');
  const size = await page.evaluate(async (bytes) => {
    const blob = new Blob([new Uint8Array(bytes)], { type: 'image/png' });
    const bitmap = await createImageBitmap(blob);

    return { width: bitmap.width, height: bitmap.height };
  }, [...saved]);

  expect(size.width).toBe(size.height);
  expect(size.width).toBeGreaterThanOrEqual(180);

  // The field took the crop as its one file, and the panel knows it is stored.
  const field = page
    .locator('.fi-fo-file-upload')
    .filter({ has: page.locator(FAVICON_INPUT) });

  await expect(field.locator('.filepond--item')).toHaveCount(1);
  await expect(field.locator('.filepond--item')).toHaveAttribute('data-filepond-item-state', 'processing-complete');

  // Save, and wait for the save to have landed rather than for the click to return: the
  // renditions are written before the row is updated.
  await Promise.all([
    page.waitForResponse((response) => response.url().includes('/livewire/update') && response.ok() && (response.request().postData() ?? '').includes('save')),
    page.getByRole('button', { name: /Opslaan|Save/ }).click(),
  ]);

  await page.goto('/admin/appearance');

  // The four previews the panel shows come from the saved file, still at their own pixel
  // sizes - a 16 is 16 CSS pixels, so a squashed square is visible here and not in a tab.
  for (const pixels of [16, 32, 96, 180]) {
    const preview = page.locator(`[data-favicon-preview="${pixels}"]`);

    await expect(preview).toHaveCount(1);
    await expect(preview).toHaveCSS('width', `${pixels}px`);
    await expect(preview).toHaveCSS('height', `${pixels}px`);
  }

  // And the saved renditions are square: one crop, three files, no letterbox.
  const href = await page.locator('[data-favicon-preview="180"]').getAttribute('src');

  expect(href).toMatch(/\/favicon-180\.png$/);

  for (const [fileName, pixels] of [['favicon-32.png', 32], ['favicon-96.png', 96], ['favicon-180.png', 180]] as const) {
    const url = (href ?? '').replace(/favicon-180\.png$/, fileName);
    const measured = await page.evaluate(async (source) => {
      const response = await fetch(source, { cache: 'no-store' });
      const bitmap = await createImageBitmap(await response.blob());

      return { width: bitmap.width, height: bitmap.height };
    }, url);

    expect(measured).toEqual({ width: pixels, height: pixels });
  }
});

test('an svg goes to the field as it is, because the browser draws it at every size', async ({ page }) => {
  await openPage(page);

  const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><rect width="24" height="24" fill="#00c000"/></svg>`;

  await page.locator(FAVICON_INPUT).setInputFiles({
    name: 'merk.svg',
    mimeType: 'image/svg+xml',
    buffer: Buffer.from(svg, 'utf8'),
  });

  // No crop offered for a vector: cropping it here would bake one size in, and the store
  // keeps it as a vector for the tab, the bookmark and the home screen alike.
  await expect(page.locator('#favicon-cropper')).toBeHidden();

  const field = page
    .locator('.fi-fo-file-upload')
    .filter({ has: page.locator(FAVICON_INPUT) });

  await expect(field.locator('.filepond--item')).toHaveCount(1);
});
