import type { Frame, Page } from '@playwright/test';
import { expect, test } from './support/admin-session';
import { save } from './support/appearance';

/*
 * The dark palette reaches the panel, and the dark preview shows it.
 *
 * Two defects, one gesture each. The panel's furniture is painted by Filament from `--gray-*`,
 * which pointed at nothing of the instance's: an admin who set a navy dark background kept
 * Filament's slate in the admin, in both modes - light only looked right because the shipped
 * light palette and Filament's grey are the same shade. And the frame behind the dark tab was
 * handed a sheet with the token block and no rules, because one `@once` for the whole page gave
 * the stylesheet to the first sheet only: a dark preview that painted nothing.
 *
 * Both are measured as a relation, never as a colour: the panel body must paint what the token
 * paints, in dark and in light, and the frame must paint the same. The hex below is the fixture
 * the spec writes, not a value the test believes.
 */

type Rgb = [number, number, number];

const DARK_SURFACE = '#2a0033';
const LIGHT_SURFACE = '#fef3c7';
const DRAFT_SURFACE = '#31003d';

/** What the panel paints on a box, and what the token itself paints, in the mode on screen.
 *
 * The pixel is the point: `oklch()`, a `color-mix()` and a hex are three spellings of one
 * colour, and `getComputedStyle` hands back whichever the author wrote. */
async function readPanel(page: Page): Promise<{ body: Rgb; card: Rgb; token: Rgb }> {
  return page.evaluate(() => {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 1;
    const context = canvas.getContext('2d');

    if (context === null) {
      throw new Error('No 2d context in this browser.');
    }

    const paint = (colour: string): [number, number, number] => {
      context.fillStyle = colour;
      context.fillRect(0, 0, 1, 1);

      const [red, green, blue] = context.getImageData(0, 0, 1, 1).data;

      return [red ?? 0, green ?? 0, blue ?? 0];
    };

    const box = (selector: string): Element | null => document.querySelector(selector);

    const probe = document.createElement('div');
    probe.style.backgroundColor = 'var(--vakproef-bg)';
    probe.style.display = 'none';
    document.body.appendChild(probe);

    const body = box('.fi-body');
    const card = box('.fi-section');
    const token = paint(getComputedStyle(probe).backgroundColor);

    probe.remove();

    if (body === null || card === null) {
      throw new Error('The panel has no body or no card to read.');
    }

    return {
      body: paint(getComputedStyle(body).backgroundColor),
      card: paint(getComputedStyle(card).backgroundColor),
      token,
    };
  });
}

/** What the specimen frame paints, and whether the shell's rules arrived in it at all. */
async function readFrame(frame: Frame | undefined): Promise<{ background: Rgb; rules: boolean }> {
  if (frame === undefined) {
    throw new Error('The frame is not on the page.');
  }

  return frame.evaluate(() => {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 1;
    const context = canvas.getContext('2d');
    const preview = document.querySelector('#appearance-preview');

    if (context === null || preview === null) {
      throw new Error('No 2d context or no sheet in the frame.');
    }

    context.fillStyle = getComputedStyle(preview).backgroundColor;
    context.fillRect(0, 0, 1, 1);

    const [red, green, blue] = context.getImageData(0, 0, 1, 1).data;

    return {
      background: [red ?? 0, green ?? 0, blue ?? 0] as [number, number, number],
      rules: Array.from(document.styleSheets).some((sheet) =>
        Array.from(sheet.cssRules as unknown as CSSRule[]).some((rule) => (rule as CSSStyleRule).selectorText === '.vp'),
      ),
    };
  });
}

const frameIn = (page: Page, mode: 'dark' | 'light'): Frame | undefined =>
  page.frames().find((candidate) => candidate.url().includes(`mode=${mode}`));

const tab = (page: Page, mode: 'dark' | 'light') =>
  page.getByRole('tab', { name: mode === 'dark' ? /Donker|Dark/ : /Licht|Light/ }).first();

async function openAppearance(page: Page, mode: 'dark' | 'light'): Promise<void> {
  await page.goto('/admin/appearance');
  await page.evaluate((value) => window.localStorage.setItem('filament:theme:mode', value), mode);
  await page.reload();
  await page.waitForFunction(
    () => (window as unknown as { Livewire?: { initialRenderIsFinished?: boolean } }).Livewire?.initialRenderIsFinished === true,
  );

  // Filament's own switch, read back: the palette below is decided by this class. It sets
  // `dark` for a dark screen and nothing at all for a light one.
  if (mode === 'dark') {
    await expect(page.locator('html')).toHaveClass(/(^|\s)dark(\s|$)/);
  } else {
    await expect(page.locator('html')).not.toHaveClass(/(^|\s)dark(\s|$)/);
  }
}

/** Writes one field and saves it, in the order the operator does it: type, then press. */
async function writeAndSave(page: Page, id: string, value: string): Promise<void> {
  await page.locator(`input[id="form.${id}"]`).fill(value);
  await save(page);
  await page.waitForTimeout(1500);
}

test('a surface token paints the panel in dark the way it does in light', async ({ page }) => {
  await openAppearance(page, 'dark');

  await tab(page, 'dark').click();
  await writeAndSave(page, 'dark.background', DARK_SURFACE);

  const dark = await readPanel(page);

  // The page is the token, in the admin's own screen, with no second palette between them.
  expect(dark.body).toEqual(dark.token);

  // And the frame behind this tab: the same page, the same token, the shell's rules present.
  const darkFrame = await readFrame(frameIn(page, 'dark'));
  expect(darkFrame.background).toEqual(dark.token);
  expect(darkFrame.rules).toBe(true);

  await openAppearance(page, 'light');

  await tab(page, 'light').click();
  await writeAndSave(page, 'light.background', LIGHT_SURFACE);

  const light = await readPanel(page);

  expect(light.body).toEqual(light.token);

  const lightFrame = await readFrame(frameIn(page, 'light'));
  expect(lightFrame.background).toEqual(light.token);
  expect(lightFrame.rules).toBe(true);

  // The two modes were given different backgrounds and paint different pages: a comparison
  // against each other, so a fix that pins both to one palette cannot pass.
  expect(dark.body).not.toEqual(light.body);
});

test('the frame behind the dark tab shows the draft while it is typed', async ({ page }) => {
  await openAppearance(page, 'dark');
  await tab(page, 'dark').click();

  const before = await readFrame(frameIn(page, 'dark'));
  expect(before.rules).toBe(true);

  // Typed only, not saved: the sheet travels to the frame as a message, and the frame it
  // lands in is the one that was served without it.
  await page.locator('input[id="form.dark.background"]').fill(DRAFT_SURFACE);
  await page.locator('input[id="form.dark.background"]').blur();

  await expect
    .poll(async () => (await readFrame(frameIn(page, 'dark'))).background, { timeout: 15_000 })
    .not.toEqual(before.background);

  const after = await readFrame(frameIn(page, 'dark'));
  expect(after.rules).toBe(true);
});
