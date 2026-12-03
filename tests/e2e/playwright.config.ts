import { defineConfig } from '@playwright/test';

/**
 * One browser, one worker, no retries: the journey shares a database with itself, so
 * two workers would invite and sign in as the same person at the same time.
 *
 * The base URL is the nginx service inside the test stack, which is also what the
 * invitation link in the mail points at, so clicking the link in Mailpit and typing the
 * address here lead to the same place.
 */
export default defineConfig({
  testDir: '.',
  timeout: 120_000,
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [['list']],
  use: {
    baseURL: process.env.APP_URL ?? 'http://nginx',
    locale: 'nl-NL',
    trace: 'retain-on-failure',
  },
});
