/**
 * Walking a browser through the second factor, the way a person does.
 *
 * Every sign-in on this stack lands on the challenge, so every journey test has to pass
 * it - there is no test-only bypass, because the bypass is the thing that would break.
 * Two shapes are needed: an account that already has a factor types a code, and an
 * account that does not (a freshly invited admin) enrols, reads the key off the page it
 * is printed on, and then types a code of its own.
 *
 * The retry is not flake-tolerance: a TOTP step is spent once per account, so a second
 * sign-in inside the same thirty seconds is refused by the server on purpose. Waiting for
 * the next window is what a person would do, and what the guard exists to force.
 */

import { expect } from '@playwright/test';
import type { Page } from '@playwright/test';

import { demoKeyFor, totp } from './totp';

export const ADMIN = 'admin@markmeijerman.eu';
export const ADMIN_PASSWORD = 'admin';

const STEP_MILLISECONDS = 30_000;

/** Which thirty-second window this worker last spent a code in, per key. */
const spent = new Map<string, number>();

function step(now: number = Date.now()): number {
  return Math.floor(now / STEP_MILLISECONDS);
}

async function waitForNextStep(): Promise<void> {
  const wait = STEP_MILLISECONDS - (Date.now() % STEP_MILLISECONDS) + 500;

  await new Promise((resolve) => setTimeout(resolve, wait));
}

export async function passSecondFactor(page: Page, key: string): Promise<void> {
  await expect(page).toHaveURL(/\/twee-factor/);

  // The server refuses a step it has already seen, so a second sign-in inside the same
  // window fails once and then costs the rest of the window: one refused request plus
  // up to thirty seconds of waiting, both of them avoidable. Waiting here, once, and
  // submitting into a fresh window instead turned a four-test spec file's sign-ins from
  // four windows of dead time into one.
  if (spent.get(key) === step()) {
    await waitForNextStep();
  }

  spent.set(key, step());

  for (let attempt = 0; attempt < 3; attempt++) {
    await page.getByLabel('2FA-code', { exact: true }).fill(totp(key));
    await page.getByRole('button', { name: 'Doorgaan' }).click();

    try {
      await page.waitForURL((url) => !url.pathname.startsWith('/twee-factor'), { timeout: 8_000 });

      return;
    } catch {
      await waitForNextStep();
    }
  }

  throw new Error('The challenge refused a code from a fresh thirty-second window three times.');
}

/**
 * The enrolment, from the choice page to the signed-in state. Returns the key it read.
 */
export async function enrolWithApp(page: Page): Promise<string> {
  await page.getByRole('button', { name: 'Authenticator-app gebruiken' }).click();

  await expect(page.getByRole('heading', { name: 'Een authenticator-app' })).toBeVisible();

  const key = await page.locator('[data-two-factor-key]').getAttribute('data-two-factor-key');

  if (key === null) {
    throw new Error('The enrolment page did not print the key an app would scan.');
  }

  await page.getByLabel('2FA-code', { exact: true }).fill(totp(key));
  await page.getByRole('button', { name: 'Bevestigen' }).click();

  // The ten recovery codes are shown once, in the response that records the factor:
  // there is no second page a test could come back to.
  await expect(page.getByRole('heading', { name: 'Je herstelcodes' })).toBeVisible();
  await expect(page.locator('.recovery-codes li')).toHaveCount(10);

  await page.getByRole('button', { name: 'Ik heb ze opgeslagen' }).click();

  return key;
}

/**
 * Whatever the account needs right now: a code if it has a factor, enrolment if not.
 */
export async function satisfySecondFactor(page: Page, key?: string): Promise<void> {
  await page.waitForURL(/\/twee-factor/);

  if (new URL(page.url()).pathname === '/twee-factor/instellen') {
    await enrolWithApp(page);

    return;
  }

  if (key === undefined) {
    throw new Error('This account asks for a code; the test has to pass the key it was seeded with.');
  }

  await passSecondFactor(page, key);
}

export async function signInAsAdmin(page: Page): Promise<void> {
  await page.goto('/admin/login');

  await page.locator('input[type=email]').fill(ADMIN);
  await page.locator('input[type=password]').fill(ADMIN_PASSWORD);
  await page.locator('button[type=submit]').click();

  await satisfySecondFactor(page, demoKeyFor(ADMIN));

  await page.waitForURL(/\/admin/);
}

export { demoKeyFor, totp };
