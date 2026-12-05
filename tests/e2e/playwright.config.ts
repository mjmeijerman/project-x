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
  /*
   * Where a failed run keeps its trace. Under the spec folder on a laptop, which is where
   * `npx playwright show-trace` looks; outside the checkout in the test stack, because
   * `tests/Arch/NoLegacyNameTest.php` walks this folder for the product's old name and a
   * trace records every network request a page made - including the one whose query string
   * carries that name. A stale trace then fails the architecture suite for a reason that
   * has nothing to do with the architecture, and a trace written while the arch suite is
   * running fails it once, intermittently, which is worse.
   */
  outputDir: process.env.PLAYWRIGHT_OUTPUT_DIR ?? 'test-results',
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
