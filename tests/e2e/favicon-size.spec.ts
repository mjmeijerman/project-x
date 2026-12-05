/**
 * A phone photograph, uploaded as it comes out of the camera roll.
 *
 * The complaint this test exists for: "ik krijg nu een error bij favicon dat het bestand te
 * groot is. bijsnijden is backend werk of frontend werk maakt niet uit, maar niet werk van
 * de gebruiker." A 512 kB ceiling was applied to the *picked* file, so the operator's own
 * photo died in validation - and the sentence told them to shrink it.
 *
 * Reading the help text cannot prove that is over. Only the journey can: hand the field a
 * file of the size a phone really produces, crop it in the panel's square, save, and then
 * look at what the panel shows. So this test draws a 4032 x 3024 photograph in the browser
 * (4-pixel blocks of noise, which is what a sensor's grain does to a JPEG encoder, so it
 * lands in the megabytes instead of the kilobytes), gives it to the field the way a person
 * does, and asserts the four previews afterwards.
 *
 * The other half of the claim lives where the shrinking happens: a functional test proves a
 * 5 MB file reaches the handler (BrandUploadSizeTest) and an integration test proves the
 * stored rendition is 180 square, under 200 kB and stripped of its EXIF
 * (BrandUploadPipelineTest). This file is the one that proves nobody is asked to shrink
 * anything on the way there.
 */

import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';

import { signInAsAdmin } from './support/second-factor';

/** The favicon field, found by its own label: the page has two uploads, and position lies. */
function iconField(page: Page): Locator {
  return page
    .locator('.fi-fo-file-upload')
    .filter({ has: page.locator('input[aria-labelledby="form.icon-label"]') });
}

/**
 * Draws a 4032 x 3024 photograph, hands the bytes to the favicon field, returns its size.
 *
 * The file goes in through the input FilePond listens to, which is how a person uploads it;
 * a dispatcher loop or a direct Livewire call would prove nothing about the field. The size
 * comes back out so the test can say what "a phone photograph" meant on this run instead of
 * asserting a file that is only big in the story.
 */
async function handOverPhoto(page: Page): Promise<number> {
  return page.evaluate(async () => {
    const width = 4032;
    const height = 3024;
    const block = 4;

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;

    const context = canvas.getContext('2d');

    if (context === null) {
      throw new Error('No 2d context.');
    }

    const image = context.createImageData(width, height);
    const data = image.data;

    // Four pixels at a time: per-pixel noise would be an InDesign test pattern, and it is
    // also the slowest thing this page could do. Four is what a 12 MP sensor's grain looks
    // like once the encoder has looked at it.
    for (let top = 0; top < height; top += block) {
      for (let left = 0; left < width; left += block) {
        const red = Math.floor(Math.random() * 256);
        const green = Math.floor(Math.random() * 256);
        const blue = Math.floor(Math.random() * 256);
        const bottom = Math.min(top + block, height);
        const right = Math.min(left + block, width);

        for (let y = top; y < bottom; y += 1) {
          let offset = (y * width + left) * 4;

          for (let x = left; x < right; x += 1) {
            data[offset] = red;
            data[offset + 1] = green;
            data[offset + 2] = blue;
            data[offset + 3] = 255;
            offset += 4;
          }
        }
      }
    }

    context.putImageData(image, 0, 0);

    const blob = await new Promise<Blob | null>((resolve) => {
      canvas.toBlob(resolve, 'image/jpeg', 0.82);
    });

    if (blob === null) {
      throw new Error('The canvas produced no jpeg.');
    }

    const input = document.querySelector<HTMLInputElement>(
      'input[aria-labelledby="form.icon-label"]',
    );

    if (input === null) {
      throw new Error('No favicon file field on this page.');
    }

    const transfer = new DataTransfer();
    transfer.items.add(new File([blob], 'IMG_2041.jpg', { type: 'image/jpeg' }));
    input.files = transfer.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));

    return blob.size;
  });
}

/** Clicks Save and waits for the save to have landed. */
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

test('a 5 MB phone photo is made square and small for us, and the four previews follow it', async ({
  page,
}) => {
  await signInAsAdmin(page);

  await page.goto('/admin/appearance');

  const field = iconField(page);
  const input = field.locator('input[aria-labelledby="form.icon-label"]');

  await expect(input).toBeAttached();

  // FilePond replaces the input it was given with its own browser input, and the cropper
  // catches the file on the change event of that one: handing a file over before the widget
  // has taken the field is a race with no crop at the end of it.
  await expect(input).toHaveClass(/filepond--browser/);

  const cropper = page.locator('#favicon-cropper');

  await expect(cropper).toHaveCount(1);

  const bytes = await handOverPhoto(page);

  // The premise, measured: this is a photograph's worth of bytes - the report was about a
  // file of exactly this size - and it is under the 12 MB the field now accepts, so what
  // follows is the panel doing the work and not the file slipping under a limit.
  expect(bytes).toBeGreaterThan(2_000_000);
  expect(bytes).toBeLessThan(12 * 1024 * 1024);

  await expect(cropper).toBeVisible();

  // A square frame, filled: at 100% the 4032 x 3024 photo covers it, so the readout says the
  // frame is 3024 x 3024 of the photo's own pixels. A wide frame here would be the logo's
  // cropper, and a tab icon cut from a 4:1 shape is the defect #40 removed.
  await expect(cropper.locator('.cropper-size')).toContainText('3024 × 3024');

  // Nothing on this page asked the operator to shrink their own file: the refusal sentence
  // is the one thing that must not be showing while a 5 MB photo is in the field.
  await expect(page.getByText(/groter dan 12 MB/)).toHaveCount(0);
  await expect(page.getByText(/The file is larger than/)).toHaveCount(0);

  await cropper.getByRole('button', { name: 'Gebruik dit vierkant' }).click();

  // The cropper hands a 512 x 512 square back to the field, and the field uploads it: the
  // server receives a square, not a 4032 x 3024 photograph. `processing-complete` is
  // FilePond saying the upload came back, which is the field holding the stored file.
  await expect(field.locator('.filepond--item')).toHaveAttribute(
    'data-filepond-item-state',
    'processing-complete',
  );

  await save(page);

  // The end of the chain, as the panel shows it: four previews, each drawn at the size it
  // claims, each pointing at a file the server wrote from that one square.
  await expect(page.locator('[data-favicon-preview]')).toHaveCount(4);

  // 16 and 32 share the 32-pixel file on purpose (the server writes 32, 96 and 180; the
  // browser's own downscale to 16 is what a classic tab does), so the expected natural
  // width is the file's, not the frame's.
  for (const [size, rendition] of [
    [16, 32],
    [32, 32],
    [96, 96],
    [180, 180],
  ] as const) {
    const preview = page.locator(`[data-favicon-preview="${size}"]`);

    await expect(preview).toHaveAttribute('src', new RegExp(`/brand/[a-z0-9-]+/favicon-${rendition}\\.png$`));

    await expect
      .poll(
        async () =>
          preview.evaluate((element) => {
            const image = element as HTMLImageElement;

            return `${image.naturalWidth}x${image.naturalHeight}`;
          }),
        { timeout: 10_000, message: `the ${size}px preview shows a ${rendition}px file` },
      )
      .toBe(`${rendition}x${rendition}`);
  }

  // And the panel says whose favicon this is: the operator's own, not the logo standing in
  // for it and not the shipped one.
  await expect(page.locator('.favicon-state')).toHaveText('Je eigen favicon wordt gebruikt.');
});
