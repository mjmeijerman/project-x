/**
 * The logo cropper, proved in pixels.
 *
 * The defect this test exists for cannot be seen by reading the preview: the preview and
 * the saved file were cropped in different coordinate spaces, so an admin saw one crop
 * and the site served another. The only honest proof is a crop the eye can predict.
 *
 * So the test draws an 800x800 image with four coloured quadrants, hands it to the file
 * field, drags the top-left quadrant under the frame, zooms in until the frame sits well
 * inside it, and then reads back: every rendition canvas, and the file that ends up in
 * the input, must show that quadrant's colour.
 *
 * Geometry, for the reader: the stage canvas is 960x600 with a 40px margin, so the frame
 * is 880x220 (4:1). Fitting an 800x800 image gives scale 1.1 and the image overflows the
 * frame vertically, which is why the test drags before it zooms: the frame centre is what
 * zooming keeps still.
 */

import { expect, test } from '@playwright/test';

const ADMIN = 'admin@markmeijerman.eu';
const ADMIN_PASSWORD = 'admin';

const RED = { r: 255, g: 0, b: 0 };

type Rgb = { r: number; g: number; b: number };

/** A file the browser made, with four quadrants, so a wrong crop shows the wrong colour. */
async function quadrants(page: import('@playwright/test').Page): Promise<void> {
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

    const input = document.querySelector<HTMLInputElement>('.fi-fo-file-upload input[type=file]');

    if (input === null) {
      throw new Error('No logo file field on this page.');
    }

    // FilePond puts a file input of its own next to the field it replaces, so "the file
    // input" is not one element: the cropper remembers which one it caught, and this mark
    // is how the test reads the crop back from that same one.
    input.dataset.cropperTarget = 'yes';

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
async function centreOf(canvas: import('@playwright/test').Locator): Promise<Rgb> {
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

function closeTo(actual: Rgb, expected: Rgb): void {
  // A scale of 3.3 samples between pixels, so a channel can land a little either side.
  expect(Math.abs(actual.r - expected.r)).toBeLessThanOrEqual(12);
  expect(Math.abs(actual.g - expected.g)).toBeLessThanOrEqual(12);
  expect(Math.abs(actual.b - expected.b)).toBeLessThanOrEqual(12);
}

test('the cropper shows the same crop in the previews and in the file it saves', async ({
  page,
}) => {
  await page.goto('/admin/login');
  await page.locator('input[type=email]').fill(ADMIN);
  await page.locator('input[type=password]').fill(ADMIN_PASSWORD);
  await page.locator('button[type=submit]').click();
  await page.waitForURL(/\/admin$/);

  await page.goto('/admin/appearance');

  const cropper = page.locator('#logo-cropper');

  // The cropper boots on the document, and fills its own labels when it does: waiting for
  // that text is waiting for the listener that will catch the file this test hands over.
  await expect(cropper.locator('.cropper-use')).toHaveText('Gebruik deze uitsnede');

  await quadrants(page);

  await expect(cropper).toBeVisible();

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
  await page.mouse.move(to.x, to.y, { steps: 12 });
  await page.mouse.up();

  // A drag that did not take would otherwise pass this test by luck: at 100% the readout
  // says how much of the image the frame covers, and 600x200 is the dragged position.
  await expect(cropper.locator('.cropper-size')).toContainText('600 × 200');

  // Zooming keeps the frame centre still, so red stays under it - and at 300% the frame
  // is 266 image pixels wide, well inside the 400-pixel quadrant.
  await cropper.locator('input[type=range]').evaluate((element) => {
    const input = element as HTMLInputElement;
    input.value = '300';
    input.dispatchEvent(new Event('input', { bubbles: true }));
  });

  await expect(cropper.locator('.cropper-zoom-value')).toHaveText('300%');

  for (const kind of ['header', 'panel', 'favicon', 'mail']) {
    closeTo(await centreOf(cropper.locator(`canvas[data-rendition="${kind}"]`)), RED);
  }

  await cropper.getByRole('button', { name: 'Gebruik deze uitsnede' }).click();

  // The file that goes up must be the crop that was shown: that equality is the fix.
  const saved = await page
    .locator('input[data-cropper-target="yes"]')
    .evaluate(async (element) => {
      const input = element as HTMLInputElement;
      const file = input.files?.[0];

      if (file === undefined) {
        throw new Error('No cropped file reached the field.');
      }

      const bitmap = await createImageBitmap(file);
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
    });

  // A field that still holds the file that was picked shows its 1:1 shape here.
  expect(Math.round(saved.ratio)).toBe(4);
  closeTo({ r: saved.r, g: saved.g, b: saved.b }, RED);
});
